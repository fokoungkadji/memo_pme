<?php

namespace App\Support;

use App\Enums\DocumentStage;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Models\Document;
use Carbon\CarbonInterface;

/**
 * État d'un document tel que l'utilisateur le voit : étape, progression, estimation, message d'échec.
 *
 * « Utilisable par l'assistant » ne dépend que de `indexed_at` (comme la recherche vectorielle) : un
 * document déjà indexé qui est réindexé reste utilisable avec sa version précédente.
 */
final readonly class DocumentProgress
{
    /** Durée minimale avant d'estimer : en dessous, la cadence n'est pas mesurable. */
    private const int ESTIMATE_MIN_ELAPSED_SECONDS = 10;

    /** Lots à avoir mesurés avant d'estimer (et au moins ce nombre de morceaux). */
    private const int ESTIMATE_MIN_BATCHES = 3;

    private const int ESTIMATE_MIN_CHUNKS = 8;

    /** Une estimation plus longue qu'une heure n'est pas fiable : on n'en montre pas. */
    private const int ESTIMATE_MAX_SECONDS = 3600;

    /** Silence au-delà duquel l'estimation est retirée : un lot dure au plus 55 secondes. */
    private const int ESTIMATE_STALE_SECONDS = 90;

    private function __construct(
        public DocumentStage $stage,
        public bool $isUsableByAssistant,
        public bool $isReindexing,
        public int $processed,
        public ?int $total,
        public ?int $percent,
        public ?int $estimatedSecondsRemaining,
        public ?string $failureMessage,
        public bool $isDelayed,
        private bool $isWatched,
    ) {}

    /**
     * @param  bool  $paused  l'indexation attend la fin d'une question du chat
     * @param  int|null  $startedAt  début des calculs d'embeddings du passage (horodatage), s'il est connu
     */
    public static function for(Document $document, bool $paused = false, ?int $startedAt = null): self
    {
        $stage = self::stageOf($document, $paused);
        $isUsable = $document->indexed_at !== null;
        $processed = (int) $document->indexing_processed;
        $total = $document->indexing_total !== null ? (int) $document->indexing_total : null;
        $isWatched = self::isWatched($stage, $document);
        $isIndexing = $stage === DocumentStage::Indexing || $stage === DocumentStage::IndexingPaused;

        return new self(
            stage: $stage,
            isUsableByAssistant: $isUsable,
            isReindexing: $isUsable && $stage->isIndexationRunning(),
            processed: $processed,
            total: $total,
            percent: $isIndexing ? self::percentOf($processed, $total) : null,
            estimatedSecondsRemaining: $stage === DocumentStage::Indexing ? self::estimate($processed, $total, $startedAt, $document->updated_at) : null,
            failureMessage: $stage === DocumentStage::IndexingFailed
                ? ($document->indexing_failure ?? IndexingFailure::Unknown)->message()
                : null,
            isDelayed: ! $isWatched && self::isWaiting($stage),
            isWatched: $isWatched,
        );
    }

    /**
     * Vrai tant que la page doit se rafraîchir (wire:poll). Un document qui attend sa lecture ou son
     * indexation depuis plus longtemps que `documents.indexing.watch_minutes` n'est plus surveillé :
     * la page le dit (`isDelayed`), au lieu de laisser croire qu'un traitement avance.
     */
    public function isInProgress(): bool
    {
        return $this->isWatched;
    }

    private static function isWatched(DocumentStage $stage, Document $document): bool
    {
        if (! self::isWaiting($stage)) {
            return $stage->isInProgress();
        }

        $limit = now()->subMinutes((int) config('documents.indexing.watch_minutes'));

        // Avant la lecture, l'attente se compte depuis la dernière écriture (dépôt ou « Réessayer »).
        if ($stage !== DocumentStage::AwaitingIndexing) {
            return $document->updated_at === null || $document->updated_at->greaterThan($limit);
        }

        return $document->extracted_at !== null && $document->extracted_at->greaterThan($limit);
    }

    /**
     * Étapes faites par le worker de la file, pendant lesquelles rien n'indique qu'il est arrêté.
     */
    private static function isWaiting(DocumentStage $stage): bool
    {
        return in_array($stage, [DocumentStage::AwaitingExtraction, DocumentStage::Extracting, DocumentStage::AwaitingIndexing], true);
    }

    private static function stageOf(Document $document, bool $paused): DocumentStage
    {
        $extraction = match ($document->extraction_status) {
            ExtractionStatus::Pending => DocumentStage::AwaitingExtraction,
            ExtractionStatus::Processing => DocumentStage::Extracting,
            ExtractionStatus::Failed => DocumentStage::ExtractionFailed,
            ExtractionStatus::Completed => null,
        };

        if ($extraction !== null) {
            return $extraction;
        }

        return match ($document->indexing_status) {
            IndexingStatus::Processing => $paused ? DocumentStage::IndexingPaused : DocumentStage::Indexing,
            IndexingStatus::Failed => DocumentStage::IndexingFailed,
            IndexingStatus::Completed => $document->indexed_at !== null ? DocumentStage::Ready : DocumentStage::AwaitingIndexing,
            IndexingStatus::Pending => DocumentStage::AwaitingIndexing,
        };
    }

    /**
     * 99 % au plus tant que le passage n'est pas publié : 100 % veut dire « prêt ».
     */
    private static function percentOf(int $processed, ?int $total): ?int
    {
        if ($total === null || $total <= 0) {
            return null;
        }

        return max(0, min(99, intdiv($processed * 100, $total)));
    }

    /**
     * Secondes restantes d'après la cadence mesurée depuis le début des calculs, ou null si elle
     * n'est pas fiable (pas d'horodatage, trop peu de morceaux ou de temps, résultat démesuré).
     */
    private static function estimate(int $processed, ?int $total, ?int $startedAt, ?CarbonInterface $lastProgressAt): ?int
    {
        if ($startedAt === null || $total === null || $total <= $processed) {
            return null;
        }

        // Plus aucun lot depuis longtemps (worker arrêté) : la cadence passée ne prédit plus rien.
        if ($lastProgressAt !== null && $lastProgressAt->lessThan(now()->subSeconds(self::ESTIMATE_STALE_SECONDS))) {
            return null;
        }

        $minChunks = max(self::ESTIMATE_MIN_CHUNKS, self::ESTIMATE_MIN_BATCHES * max(1, (int) config('ai.rag.index_chunks_per_job')));
        $elapsed = now()->getTimestamp() - $startedAt;

        if ($processed < $minChunks || $elapsed < self::ESTIMATE_MIN_ELAPSED_SECONDS) {
            return null;
        }

        $seconds = (int) round(($total - $processed) * $elapsed / $processed);

        return $seconds <= self::ESTIMATE_MAX_SECONDS ? $seconds : null;
    }
}
