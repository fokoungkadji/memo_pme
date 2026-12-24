<?php

namespace App\Jobs;

use App\Enums\IndexingFailure;
use App\Services\Rag\DocumentIndexer;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Première étape de l'indexation : découpe le texte extrait et prépare les
 * brouillons, puis met en file le premier lot d'embeddings (EmbedDocumentChunks).
 *
 * Le job tire l'identifiant du passage à sa création : une nouvelle tentative
 * reprend son propre passage, et un passage plus récent rend celui-ci obsolète.
 * Il ne reçoit que le numéro du document (pas le modèle, donc pas son texte).
 */
class StartDocumentIndexing implements ShouldQueue
{
    use Queueable;

    /** Illimité : la limite est le temps (retryUntil) et le nombre d'erreurs (maxExceptions). */
    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 55;

    public bool $failOnTimeout = true;

    public string $run;

    /**
     * @param  string|null  $run  Passage déjà réservé par l'appelant (« Réessayer »), sinon tiré ici.
     */
    public function __construct(public int $documentId, ?string $run = null)
    {
        $this->run = $run ?? (string) Str::uuid();
        $this->onQueue((string) config('ai.rag.index_queue'));
    }

    public function handle(DocumentIndexer $indexer): void
    {
        if ($indexer->prepare($this->documentId, $this->run)) {
            EmbedDocumentChunks::dispatch($this->documentId, $this->run);
        }
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHour();
    }

    public function failed(?Throwable $exception): void
    {
        app(DocumentIndexer::class)->fail($this->documentId, $this->run, IndexingFailure::fromException($exception), $exception);
    }
}
