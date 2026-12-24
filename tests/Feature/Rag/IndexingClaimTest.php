<?php

namespace Tests\Feature\Rag;

use App\Enums\IndexingStatus;
use App\Jobs\StartDocumentIndexing;
use App\Services\Rag\DocumentIndexer;
use App\Services\Rag\IndexingDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * MariaDB compte 0 ligne modifiée quand une mise à jour réécrit les mêmes valeurs : un job qui démarre
 * la même seconde que la réservation du passage (IndexingDispatcher) ne doit pas croire l'avoir perdu.
 */
class IndexingClaimTest extends IndexingTestCase
{
    public function test_a_job_starting_in_the_same_second_as_the_reservation_still_prepares_its_run(): void
    {
        Queue::fake();
        $this->freezeTime();
        $document = $this->documentWithText();

        $this->assertTrue(app(IndexingDispatcher::class)->start($document, [IndexingStatus::Pending]));
        $run = $document->refresh()->indexing_run;

        $this->assertTrue($this->app->make(DocumentIndexer::class)->prepare($document->id, $run));
        $this->assertGreaterThan(0, (int) $document->refresh()->indexing_total);
        $this->assertGreaterThan(0, DB::table('document_chunk_drafts')->where('run_id', $run)->count());
    }

    public function test_the_whole_pipeline_runs_when_the_worker_is_instant(): void
    {
        $this->freezeTime();
        $document = $this->documentWithText();
        $chunkCountBefore = $document->chunks()->count();

        $this->assertTrue(app(IndexingDispatcher::class)->start($document, [IndexingStatus::Pending]));

        $document->refresh();
        $this->assertSame(IndexingStatus::Completed, $document->indexing_status);
        $this->assertGreaterThan($chunkCountBefore, $document->chunks()->count());
    }

    public function test_a_replaced_run_is_still_refused(): void
    {
        Queue::fake();
        $document = $this->documentWithText();
        app(IndexingDispatcher::class)->start($document, [IndexingStatus::Pending]);

        $this->assertFalse($this->app->make(DocumentIndexer::class)->prepare($document->id, (string) Str::uuid()));
        $this->assertSame(0, DB::table('document_chunk_drafts')->count());
    }

    public function test_publishing_without_any_draft_never_erases_the_index_of_the_document(): void
    {
        Queue::fake();
        $document = $this->documentWithText();
        $this->app->call([new StartDocumentIndexing($document->id), 'handle']);
        $run = $document->refresh()->indexing_run;
        $indexer = $this->app->make(DocumentIndexer::class);
        while ($indexer->embedBatch($document->id, $run, $this->embeddings, 50) > 0) {
            // un lot de plus
        }
        $indexer->publish($document->id, $run);
        $chunks = $document->chunks()->count();
        $this->assertGreaterThan(0, $chunks);

        // Un nouveau passage réservé, mais dont le brouillon n'a jamais été écrit (job de départ perdu).
        $this->assertTrue(app(IndexingDispatcher::class)->start($document->refresh(), [IndexingStatus::Completed]));
        $orphanRun = $document->refresh()->indexing_run;

        $this->assertNull($indexer->publish($document->id, $orphanRun));
        $this->assertSame($chunks, $document->chunks()->count(), 'Les morceaux publiés restent en place.');
    }
}
