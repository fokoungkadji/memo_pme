<?php

namespace App\Services\Rag;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Models\DocumentChunk;
use Illuminate\Database\Eloquent\Builder;

/**
 * Chiffres de l'indexation, tous comptes confondus (`ai:check`, espace admin). Aucun contenu :
 * seulement des nombres.
 */
class IndexingStatistics
{
    /**
     * Silence au-delà duquel `ai:check` signale un passage d'indexation « en cours » : un lot dure
     * au plus `index_job_timeout` (55 s) et chaque lot ou chaque pause écrit `updated_at`. Bien avant
     * le passage en échec par `documents:recover-indexing` (plus de 9 min).
     */
    public const int STALL_WARNING_SECONDS = 180;

    /**
     * Documents qui attendent leur lecture ou leur indexation depuis plus de
     * `documents.indexing.watch_minutes` : signe probable d'un worker de file arrêté.
     */
    public function waitingTooLong(): int
    {
        $limit = now()->subMinutes((int) config('documents.indexing.watch_minutes'));

        // Mêmes repères que DocumentProgress : renommer un document ne relance pas son attente d'indexation.
        return Document::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->whereIn('extraction_status', [ExtractionStatus::Pending->value, ExtractionStatus::Processing->value])
                    ->where('updated_at', '<', $limit))
                ->orWhere(fn (Builder $query) => $query
                    ->where('extraction_status', ExtractionStatus::Completed->value)
                    ->where('indexing_status', IndexingStatus::Pending->value)
                    ->where('extracted_at', '<', $limit)))
            ->count();
    }

    /** Documents en cours d'indexation sans signe de vie depuis plus de STALL_WARNING_SECONDS. */
    public function stalled(): int
    {
        return Document::query()
            ->where('indexing_status', IndexingStatus::Processing->value)
            ->where('updated_at', '<', now()->subSeconds(self::STALL_WARNING_SECONDS))
            ->count();
    }

    /**
     * `pending` : documents extraits qui attendent leur indexation ; `staleChunks` : morceaux
     * calculés par un autre modèle que EMBED_MODEL (la colonne n'est jamais nulle) ; `stalled` :
     * documents en cours sans signe de vie depuis plus de STALL_WARNING_SECONDS.
     *
     * @return array{pending: int, processing: int, failed: int, stalled: int, staleChunks: int}
     */
    public function summary(): array
    {
        $counts = Document::query()
            ->selectRaw('indexing_status, COUNT(*) AS total')
            ->where('extraction_status', ExtractionStatus::Completed->value)
            ->groupBy('indexing_status')
            ->pluck('total', 'indexing_status');

        return [
            'pending' => (int) ($counts[IndexingStatus::Pending->value] ?? 0),
            'processing' => (int) ($counts[IndexingStatus::Processing->value] ?? 0),
            'failed' => (int) ($counts[IndexingStatus::Failed->value] ?? 0),
            'stalled' => $this->stalled(),
            'staleChunks' => DocumentChunk::query()->where('embedding_model', '!=', (string) config('ai.embeddings.model'))->count(),
        ];
    }
}
