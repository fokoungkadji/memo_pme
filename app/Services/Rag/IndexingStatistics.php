<?php

namespace App\Services\Rag;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Models\DocumentChunk;

/**
 * Chiffres de l'indexation, tous comptes confondus (`ai:check`, espace admin). Aucun contenu :
 * seulement des nombres.
 */
class IndexingStatistics
{
    /**
     * @return array{pending: int, processing: int, failed: int, staleChunks: int}
     *                                                                             pending : documents extraits qui attendent leur indexation ;
     *                                                                             staleChunks : morceaux calculés par un autre modèle que EMBED_MODEL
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
            'staleChunks' => DocumentChunk::query()->where('embedding_model', '!=', (string) config('ai.embeddings.model'))->count(),
        ];
    }
}
