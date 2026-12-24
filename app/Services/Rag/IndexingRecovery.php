<?php

namespace App\Services\Rag;

use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Jobs\EmbedDocumentChunks;
use App\Models\Document;
use Illuminate\Support\Facades\DB;

/**
 * Récupération après un arrêt brutal du worker (commande planifiée `documents:recover-indexing`).
 *
 * - Un passage « en cours » sans signe de vie passe en échec (cause : délai dépassé) : la page
 *   montre alors « Réessayer l'indexation ». Les signes de vie sont `documents.updated_at`,
 *   écrit à chaque lot et à chaque pause (IndexingPause).
 * - Les brouillons dont le passage n'est plus le passage courant de leur document sont effacés.
 *   Un document supprimé n'en laisse jamais : la clé étrangère composite les supprime en cascade.
 */
class IndexingRecovery
{
    /** Marge ajoutée au plus long silence normal d'un job (nouvelle tentative, reprise par la file). */
    private const int MARGIN_SECONDS = 120;

    public function __construct(private readonly DocumentIndexer $indexer) {}

    /**
     * Silence (en secondes) à partir duquel un passage est jugé bloqué : plus que le plus long
     * temps normal entre deux signes de vie, soit l'attente avant une nouvelle tentative, plus la
     * durée du job, plus le temps que met la file à reprendre un job dont le worker est mort,
     * plus l'attente d'une pause du chat.
     */
    public function stalledAfterSeconds(): int
    {
        return EmbedDocumentChunks::MAX_BACKOFF_SECONDS
            + (int) config('ai.rag.index_job_timeout')
            + (int) config('queue.connections.database.retry_after')
            + (int) config('ai.rag.index_pause.delay_seconds')
            + self::MARGIN_SECONDS;
    }

    /**
     * @return int nombre de documents passés en échec
     */
    public function failStalledRuns(): int
    {
        $failed = 0;

        Document::query()
            ->select(['id', 'indexing_run'])
            ->where('indexing_status', IndexingStatus::Processing->value)
            ->where('updated_at', '<', now()->subSeconds($this->stalledAfterSeconds()))
            ->each(function (Document $document) use (&$failed): void {
                $this->indexer->fail($document->id, $document->indexing_run, IndexingFailure::Timeout);
                $failed++;
            });

        return $failed;
    }

    /**
     * @return int nombre de lignes de brouillon supprimées
     */
    public function deleteOrphanDrafts(): int
    {
        return DB::delete(
            'DELETE d FROM document_chunk_drafts d JOIN documents doc ON doc.id = d.document_id '
            .'WHERE NOT (doc.indexing_status = ?) OR doc.indexing_run IS NULL OR doc.indexing_run <> d.run_id',
            [IndexingStatus::Processing->value],
        );
    }
}
