<?php

namespace App\Jobs;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Enums\AiRetry;
use App\Enums\IndexingFailure;
use App\Services\Rag\DocumentIndexer;
use App\Services\Rag\IndexingPause;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Calcule l'embedding d'un lot de morceaux d'un document (`ai.rag.index_chunks_per_job`),
 * puis se remet lui-même en file pour le lot suivant, ou publie le résultat à la fin.
 *
 * Un job court par lot, remis en queue de file : les extractions et les factures qui
 * arrivent entre deux lots passent avant la suite de l'indexation, et la progression
 * avance à chaque lot. Aucune requête de l'utilisateur n'est décomptée : l'indexation
 * n'appelle pas CreditService.
 *
 * Erreurs de l'IA : une erreur passagère est retentée avec une attente croissante,
 * un disjoncteur ouvert remet le job à plus tard, une erreur définitive marque
 * l'échec du document (la cause seule est enregistrée).
 */
class EmbedDocumentChunks implements ShouldQueue
{
    use Queueable;

    /** Illimité : la limite est le temps (retryUntil) et le nombre d'erreurs (maxExceptions). */
    public int $tries = 0;

    public int $maxExceptions = 3;

    /** Plus longue attente entre deux essais (voir backoff()) ; la récupération des indexations bloquées s'en sert. */
    public const int MAX_BACKOFF_SECONDS = 300;

    public int $timeout;

    public bool $failOnTimeout = true;

    public function __construct(public int $documentId, public string $run)
    {
        $this->timeout = (int) config('ai.rag.index_job_timeout');
        $this->onQueue((string) config('ai.rag.index_queue'));
    }

    public function handle(DocumentIndexer $indexer, EmbeddingGenerator $embeddings, IndexingPause $pause): void
    {
        // Le chat passe avant : reprendre un peu plus tard, sans erreur ni tentative comptée.
        if ($pause->shouldPause($this->run)) {
            $this->release($pause->delaySeconds());

            return;
        }

        try {
            $remaining = $indexer->embedBatch(
                $this->documentId,
                $this->run,
                $embeddings,
                (int) config('ai.rag.index_chunks_per_job'),
            );
        } catch (AiProviderException $exception) {
            $this->handleProviderError($exception, $indexer);

            return;
        }

        if ($remaining === null) {
            $pause->clear($this->run);

            return;
        }

        if ($remaining > 0) {
            self::dispatch($this->documentId, $this->run);

            return;
        }

        $pause->clear($this->run);

        // Faux : des morceaux sans vecteur sont réapparus entre le calcul et la publication ; un lot de plus les reprend.
        if ($indexer->publish($this->documentId, $this->run) === false) {
            self::dispatch($this->documentId, $this->run);
        }
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, self::MAX_BACKOFF_SECONDS];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    public function failed(?Throwable $exception): void
    {
        app(DocumentIndexer::class)->fail($this->documentId, $this->run, IndexingFailure::fromException($exception), $exception);
        app(IndexingPause::class)->clear($this->run);
    }

    private function handleProviderError(AiProviderException $exception, DocumentIndexer $indexer): void
    {
        if ($exception instanceof AiProviderUnavailableException && $exception->circuitOpen) {
            // Le disjoncteur se referme tout seul : reprendre un peu après, sans compter une erreur.
            $this->release(max(5, (int) config('ai.circuit.open_seconds') + 5));

            return;
        }

        if ($exception->retry !== AiRetry::Never) {
            throw $exception;
        }

        $indexer->fail($this->documentId, $this->run, IndexingFailure::fromException($exception), $exception);
        app(IndexingPause::class)->clear($this->run);
    }
}
