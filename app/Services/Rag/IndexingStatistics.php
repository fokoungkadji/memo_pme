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
        return Document::query()
            ->where('updated_at', '<', now()->subMinutes((int) config('documents.indexing.watch_minutes')))
            ->where(fn (Builder $query) => $query
                ->whereIn('extraction_status', [ExtractionStatus::Pending->value, ExtractionStatus::Processing->value])
                ->orWhere(fn (Builder $query) => $query
                    ->where('extraction_status', ExtractionStatus::Completed->value)
                    ->where('indexing_status', IndexingStatus::Pending->value)))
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
            'stalled' => Document::query()
                ->where('indexing_status', IndexingStatus::Processing->value)
                ->where('updated_at', '<', now()->subSeconds(self::STALL_WARNING_SECONDS))
                ->count(),
            'staleChunks' => DocumentChunk::query()->where('embedding_model', '!=', (string) config('ai.embeddings.model'))->count(),
        ];
    }
}
