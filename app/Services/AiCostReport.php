<?php

namespace App\Services;

use App\Models\AiPricing;
use App\Models\AiRequest;
use App\Models\User;
use App\Support\AiCostTotals;
use App\Support\AiCostUserGroup;
use App\Support\AiCostUserGroups;
use App\Support\LikePattern;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/**
 * Lecture des requêtes IA pour l'espace d'administration (docs/ai.md § 27) : liste paginée, totaux et
 * regroupements. Tout se calcule en SQL (une requête par regroupement, jamais une par ligne) et ne lit
 * que des nombres et l'identité du compte : ni question, ni réponse, ni message.
 *
 * Le coût compte la génération seulement (les embeddings ne sont pas comptés). Une requête sans coût
 * n'est jamais ajoutée comme 0 : `AiCostTotals::$withoutCost` les compte à part.
 */
class AiCostReport
{
    public const int TOP_USERS = 10;

    private const string AGGREGATES = 'COUNT(*) AS requests,
        COALESCE(SUM(input_tokens), 0) AS input_tokens,
        COALESCE(SUM(output_tokens), 0) AS output_tokens,
        COALESCE(SUM(estimated_cost_micros), 0) AS cost_micros,
        COALESCE(SUM(estimated_cost_micros IS NULL), 0) AS without_cost,
        COALESCE(SUM(cost_status = \'estimated\'), 0) AS estimated_cost';

    /**
     * Les requêtes de la période, la plus récente d'abord.
     *
     * @return LengthAwarePaginator<int, AiRequest>
     */
    public function requests(AiCostFilters $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->select(['id', 'user_id', 'model', 'input_tokens', 'output_tokens', 'estimated_cost_micros', 'cost_status', 'status', 'created_at'])
            ->with('user:id,name,email')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Les requêtes de la période pour l'export CSV (docs/ai.md § 28), de la plus ancienne enregistrée à la plus
     * récente, lues par paquets : la mémoire reste constante et les comptes se chargent en une requête par
     * paquet (jamais une par ligne). Seulement l'identifiant et l'email du compte, jamais son nom.
     *
     * @return LazyCollection<int, AiRequest>
     */
    public function exportRows(AiCostFilters $filters, int $chunkSize = 500): LazyCollection
    {
        return $this->filtered($filters)
            ->select(['id', 'user_id', 'model', 'input_tokens', 'output_tokens', 'estimated_cost_micros', 'cost_status', 'status', 'created_at'])
            ->with('user:id,email')
            ->lazyById($chunkSize);
    }

    public function totals(AiCostFilters $filters): AiCostTotals
    {
        $row = $this->filtered($filters)->toBase()->selectRaw(self::AGGREGATES)->first();

        return $row === null ? new AiCostTotals : AiCostTotals::fromRow($row);
    }

    /**
     * Totaux par jour du fuseau d'affichage, tous les jours de la période (zéro compris), du plus ancien
     * au plus récent. On groupe par heure UTC (`DATE_FORMAT` relit la valeur telle que Laravel l'a écrite, quel que soit le fuseau de la session MariaDB ; `UNIX_TIMESTAMP` le décalerait), puis on replie
     * les heures sur les jours d'Europe/Paris : une journée de changement d'heure dure 23 ou 25 h.
     *
     * @return array<string, AiCostTotals> clé : AAAA-MM-JJ
     */
    public function byDay(AiCostFilters $filters): array
    {
        $timezone = (string) config('app.display_timezone');

        $days = [];
        for ($day = $filters->from->setTimezone($timezone)->startOfDay(); $day->utc()->lessThan($filters->to); $day = $day->addDay()->startOfDay()) {
            $days[$day->format('Y-m-d')] = new AiCostTotals;
        }

        $rows = $this->filtered($filters)->toBase()
            ->selectRaw('DATE_FORMAT(created_at, \'%Y-%m-%d %H\') AS bucket, '.self::AGGREGATES)
            ->groupBy('bucket')
            ->get();

        foreach ($rows as $row) {
            $key = CarbonImmutable::createFromFormat('!Y-m-d H', (string) $row->bucket, 'UTC')->setTimezone($timezone)->format('Y-m-d');
            $days[$key] = ($days[$key] ?? new AiCostTotals)->plus(AiCostTotals::fromRow($row));
        }

        ksort($days);

        return $days;
    }

    /**
     * Totaux par modèle, les plus coûteux d'abord.
     *
     * @return array<string, AiCostTotals>
     */
    public function byModel(AiCostFilters $filters): array
    {
        $rows = $this->filtered($filters)->toBase()
            ->selectRaw('model, '.self::AGGREGATES)
            ->groupBy('model')
            ->orderByDesc('cost_micros')
            ->orderByDesc('requests')
            ->orderBy('model')
            ->get();

        $models = [];
        foreach ($rows as $row) {
            $models[(string) $row->model] = AiCostTotals::fromRow($row);
        }

        return $models;
    }

    /**
     * Les dix comptes les plus coûteux (le total des comptes supprimés est un seul groupe sans compte) et
     * le reste en une ligne. `$totals` : les totaux déjà calculés de la période, pour ne pas les relire.
     */
    public function byUser(AiCostFilters $filters, ?AiCostTotals $totals = null): AiCostUserGroups
    {
        $rows = $this->filtered($filters)->toBase()
            ->selectRaw('user_id, COUNT(*) OVER () AS group_count, '.self::AGGREGATES)
            ->groupBy('user_id')
            ->orderByDesc('cost_micros')
            ->orderByDesc('requests')
            ->orderBy('user_id')
            ->limit(self::TOP_USERS)
            ->get();

        $users = User::query()
            ->select(['id', 'name', 'email'])
            ->whereKey($rows->pluck('user_id')->filter()->all())
            ->get()
            ->keyBy('id');

        $top = [];
        $shown = new AiCostTotals;
        foreach ($rows as $row) {
            $group = AiCostTotals::fromRow($row);
            $shown = $shown->plus($group);
            $top[] = new AiCostUserGroup($row->user_id === null ? null : $users->get((int) $row->user_id), $group);
        }

        $groupCount = $rows->isEmpty() ? 0 : (int) $rows->first()->group_count;
        $othersGroupCount = max(0, $groupCount - count($top));

        if ($othersGroupCount === 0) {
            return new AiCostUserGroups($top, null, 0);
        }

        return new AiCostUserGroups($top, ($totals ?? $this->totals($filters))->minus($shown), $othersGroupCount);
    }

    /**
     * Le modèle existe-t-il quelque part, dans une requête enregistrée (quelle que soit sa date) ou dans la
     * grille tarifaire ? Sert à signaler un filtre de modèle inconnu, comme un statut inconnu (docs/ai.md § 27).
     * Même comparaison que le filtre lui-même (`where model = ?`).
     */
    public function isKnownModel(string $model): bool
    {
        return AiRequest::query()->where('model', $model)->exists()
            || AiPricing::query()->where('model', $model)->exists();
    }

    /**
     * Les modèles à proposer dans le filtre : ceux de la période (sans le filtre de modèle lui-même) et
     * ceux de la grille tarifaire, sans doublon, par ordre alphabétique.
     *
     * @return list<string>
     */
    public function models(AiCostFilters $filters): array
    {
        $used = $this->filtered($filters->withModel(null))->toBase()->distinct()->pluck('model')->all();
        $priced = AiPricing::query()->toBase()->distinct()->pluck('model')->all();

        $models = array_values(array_unique([...$used, ...$priced]));
        sort($models, SORT_STRING | SORT_FLAG_CASE);

        return $models;
    }

    /**
     * @return Builder<AiRequest>
     */
    private function filtered(AiCostFilters $filters): Builder
    {
        $search = $filters->userSearch === null ? '' : trim($filters->userSearch);

        return AiRequest::query()
            ->where('created_at', '>=', $filters->from)
            ->where('created_at', '<', $filters->to)
            ->when($filters->userId, fn (Builder $query, int $userId) => $query->where('user_id', $userId))
            ->when($search !== '', fn (Builder $query) => $query->whereIn('user_id', User::query()
                ->select('id')
                ->where(fn (Builder $owner) => $owner
                    ->where('email', 'like', LikePattern::contains($search))
                    ->orWhere('name', 'like', LikePattern::contains($search)))))
            ->when($filters->model, fn (Builder $query, string $model) => $query->where('model', $model))
            ->when($filters->status, fn (Builder $query, $status) => $query->where('status', $status->value));
    }
}
