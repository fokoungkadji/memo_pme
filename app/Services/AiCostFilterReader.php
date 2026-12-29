<?php

namespace App\Services;

use App\Enums\AnswerOutcome;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Lecture des critères de la page « Coûts IA » (tâche 22.3, extraite en 22.4) : la page et l'export CSV
 * y passent avec les mêmes paramètres d'adresse, donc le fichier contient exactement ce que la page montre.
 *
 * La période se saisit en jours du fuseau d'affichage (Europe/Paris), les 30 derniers jours par défaut,
 * un an au plus. Une valeur invalide est ignorée et le dit dans `warnings` : date illisible, statut, compte
 * ou modèle inconnu (un modèle qui n'est ni dans une requête enregistrée ni dans la grille tarifaire).
 */
final class AiCostFilterReader
{
    public const int DEFAULT_DAYS = 30;

    public const int MAX_DAYS = 366;

    private const int TEXT_MAX_LENGTH = 255;

    private const int ID_MAX_DIGITS = 18;

    private const string DATE_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    public function __construct(private readonly AiCostReport $report) {}

    /**
     * @return array{filters: AiCostFilters, warnings: list<string>, accountId: int|null}
     */
    public function read(string $from, string $to, string $user, string $account, string $model, string $status): array
    {
        $warnings = [];
        $timezone = (string) config('app.display_timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $fromDay = $this->localDay($from, $timezone);
        $toDay = $this->localDay($to, $timezone);

        if ($from !== '' && $fromDay === null) {
            $warnings[] = __('admin.filters.invalid_from');
        }

        if ($to !== '' && $toDay === null) {
            $warnings[] = __('admin.filters.invalid_to');
        }

        $end = $toDay ?? $today;
        $start = $fromDay ?? $end->subDays(self::DEFAULT_DAYS - 1);

        if ($start->greaterThan($end)) {
            $warnings[] = __('admin.ai_costs.warnings.inverted_period', ['from' => $start->format('d/m/Y'), 'to' => $end->format('d/m/Y')]);
        } elseif ($start->diffInDays($end) >= self::MAX_DAYS) {
            $start = $end->subDays(self::MAX_DAYS - 1);
            $warnings[] = __('admin.ai_costs.warnings.period_capped', ['from' => $start->format('d/m/Y'), 'to' => $end->format('d/m/Y')]);
        }

        $outcome = AnswerOutcome::tryFrom($status);

        if ($status !== '' && $outcome === null) {
            $warnings[] = __('admin.ai_costs.warnings.invalid_status');
        }

        $accountId = $this->accountId($account);

        if (trim($account) !== '' && $accountId === null) {
            $warnings[] = __('admin.ai_costs.warnings.invalid_account');
        }

        $userSearch = mb_substr(trim($user), 0, self::TEXT_MAX_LENGTH);
        $modelName = mb_substr(trim($model), 0, self::TEXT_MAX_LENGTH);

        if ($modelName !== '' && ! $this->report->isKnownModel($modelName)) {
            $warnings[] = __('admin.ai_costs.warnings.invalid_model');
            $modelName = '';
        }

        $filters = new AiCostFilters(
            // Début à minuit dans le fuseau d'affichage ; fin = minuit du lendemain (une journée de changement d'heure dure 23 ou 25 h).
            from: $start->utc(),
            to: $end->addDay()->startOfDay()->utc(),
            userId: $accountId,
            userSearch: $userSearch === '' ? null : $userSearch,
            model: $modelName === '' ? null : $modelName,
            status: $outcome,
        );

        return ['filters' => $filters, 'warnings' => $warnings, 'accountId' => $accountId];
    }

    /**
     * Les mêmes critères, saisis sous leurs noms d'adresse (`du`, `au`, `utilisateur`, `compte`, `modele`,
     * `statut`) ; une valeur absente ou qui n'est pas un texte (`?du[]=1`) compte pour vide.
     *
     * @param  array<array-key, mixed>  $query
     * @return array{filters: AiCostFilters, warnings: list<string>, accountId: int|null}
     */
    public function readQuery(array $query): array
    {
        $text = fn (string $name): string => is_string($query[$name] ?? null) ? $query[$name] : '';

        return $this->read($text('du'), $text('au'), $text('utilisateur'), $text('compte'), $text('modele'), $text('statut'));
    }

    private function accountId(string $account): ?int
    {
        $account = trim($account);

        return preg_match('/^[1-9][0-9]{0,'.(self::ID_MAX_DIGITS - 1).'}$/', $account) === 1 ? (int) $account : null;
    }

    /**
     * Minuit du jour saisi (AAAA-MM-JJ) dans le fuseau d'affichage ; null si la date est vide ou invalide.
     */
    private function localDay(string $date, string $timezone): ?CarbonImmutable
    {
        if (preg_match(self::DATE_PATTERN, $date) !== 1) {
            return null;
        }

        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);
        } catch (Throwable) {
            return null;
        }

        // createFromFormat accepte « 2026-13-45 » en débordant sur les mois suivants : on le refuse.
        if ($day === null || $day->format('Y-m-d') !== $date) {
            return null;
        }

        return $day;
    }
}
