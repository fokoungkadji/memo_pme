<?php

namespace App\Services\Rag\Answering;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Enums\NoSourcesReason;
use App\Models\User;

/**
 * Les documents d'un compte permettent-ils de chercher une réponse ? (docs/ai.md § 18)
 *
 * Une seule requête de comptage, avant l'embedding de la question : sans document prêt, inutile
 * d'appeler l'IA. « Prêt » = `indexed_at` renseigné, comme VectorSearch (un document en
 * réindexation, ou dont la réindexation a échoué, reste prêt : ses anciens morceaux sont trouvables).
 * Dès qu'un document est prêt, aucune raison n'est rendue, même si d'autres sont en préparation ou
 * en échec : la recherche se fait sur les documents prêts.
 */
class DocumentReadiness
{
    /**
     * La raison pour laquelle aucune recherche n'est possible, ou null si au moins un document est prêt.
     */
    public function blockingReason(User $user): ?NoSourcesReason
    {
        $extractionInProgress = [ExtractionStatus::Pending->value, ExtractionStatus::Processing->value];
        $indexingInProgress = [IndexingStatus::Pending->value, IndexingStatus::Processing->value];

        $counts = $user->documents()
            ->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(indexed_at IS NOT NULL), 0) AS ready')
            ->selectRaw(
                'COALESCE(SUM(indexed_at IS NULL AND (extraction_status IN (?, ?) OR (extraction_status = ? AND indexing_status IN (?, ?)))), 0) AS preparing',
                [...$extractionInProgress, ExtractionStatus::Completed->value, ...$indexingInProgress],
            )
            ->first();

        return match (true) {
            (int) $counts->ready > 0 => null,
            (int) $counts->total === 0 => NoSourcesReason::NoDocuments,
            (int) $counts->preparing > 0 => NoSourcesReason::DocumentsPreparing,
            default => NoSourcesReason::DocumentsUnusable,
        };
    }
}
