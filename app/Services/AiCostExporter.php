<?php

namespace App\Services;

use App\Models\AiRequest;
use App\Support\CsvCell;
use App\Support\MicroEuros;
use App\Support\NumberFormat;

/**
 * Export CSV des requêtes IA de la page « Coûts IA » (docs/ai.md § 28) : une ligne par requête de la période
 * et des filtres, lue avec les mêmes critères que la page (`AiCostFilterReader`).
 *
 * Le fichier contient des données personnelles (identifiant et email du compte) : jamais le nom, ni une
 * question, ni une réponse. Il est écrit pour un tableur français : marque d'ordre des octets UTF-8,
 * séparateur « ; », virgule décimale, fins de ligne CRLF. Tout texte passe par `CsvCell::text()` (formules
 * neutralisées, guillemets). Un coût ou un nombre de tokens inconnu est une cellule vide, jamais 0.
 * Le coût est celui de la génération seulement (les embeddings ne sont pas comptés).
 */
class AiCostExporter
{
    /** Au-delà, l'export est refusé (il faudrait réduire la période ou ajouter un filtre). */
    public const int MAX_ROWS = 100_000;

    public const int CHUNK_SIZE = 500;

    /** Clé de session par laquelle le contrôleur dit à la page pourquoi l'export a été refusé. */
    public const string REFUSAL_FLASH_KEY = 'ai_cost_export_refusal';

    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";

    public function __construct(
        private readonly AiCostReport $report,
        public readonly int $maxRows = self::MAX_ROWS,
        private readonly int $chunkSize = self::CHUNK_SIZE,
    ) {}

    public function isTooLarge(int $rowCount): bool
    {
        return $rowCount > $this->maxRows;
    }

    public function refusalMessage(int $rowCount): string
    {
        return __('admin.ai_costs.export.too_large', [
            'max' => NumberFormat::integer($this->maxRows),
            'count' => NumberFormat::integer($rowCount),
        ]);
    }

    /**
     * Nom du fichier : la période en jours du fuseau d'affichage, sans aucune saisie de l'utilisateur.
     */
    public function filename(AiCostFilters $filters): string
    {
        $timezone = (string) config('app.display_timezone');

        return 'couts-ia_'.$filters->from->setTimezone($timezone)->format('Y-m-d').'_'.$filters->to->subSecond()->setTimezone($timezone)->format('Y-m-d').'.csv';
    }

    /**
     * Écrit tout le fichier (marque d'ordre des octets, en-têtes, une ligne par requête) dans le flux.
     *
     * @param  resource  $stream
     */
    public function write($stream, AiCostFilters $filters): void
    {
        fwrite($stream, self::BYTE_ORDER_MARK);

        /** @var list<string> $columns */
        $columns = trans('admin.ai_costs.export.columns');
        $this->writeLine($stream, array_map(CsvCell::text(...), $columns));

        foreach ($this->report->exportRows($filters, $this->chunkSize) as $request) {
            $this->writeLine($stream, $this->row($request));
        }
    }

    /**
     * @param  resource  $stream
     * @param  list<string>  $cells
     */
    private function writeLine($stream, array $cells): void
    {
        fwrite($stream, CsvCell::line($cells).CsvCell::LINE_END);
    }

    /**
     * @return list<string>
     */
    private function row(AiRequest $request): array
    {
        $timezone = (string) config('app.display_timezone');

        return [
            $request->created_at?->timezone($timezone)->format('Y-m-d H:i:s') ?? '',
            $request->user_id === null ? '' : (string) $request->user_id,
            CsvCell::text($request->user->email ?? ''),
            CsvCell::text($request->model),
            CsvCell::text($request->status === null ? '' : __('admin.ai_costs.statuses.'.$request->status->value)),
            $request->input_tokens === null ? '' : (string) $request->input_tokens,
            $request->output_tokens === null ? '' : (string) $request->output_tokens,
            $request->estimated_cost_micros === null ? '' : MicroEuros::plain($request->estimated_cost_micros),
            CsvCell::text(__('admin.ai_costs.cost.'.($request->cost_status->value ?? 'not_computed'))),
        ];
    }
}
