<?php

namespace Tests\Feature\Rag;

use App\Ai\Queue\GenerationQueue;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Jobs\EmbedDocumentChunks;
use App\Jobs\StartDocumentIndexing;
use App\Models\Document;
use App\Services\DocumentService;
use App\Services\Rag\IndexingRecovery;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

class IndexingRecoveryTest extends IndexingTestCase
{
    private function stalledSeconds(): int
    {
        return $this->app->make(IndexingRecovery::class)->stalledAfterSeconds();
    }

    private function runningDocument(): Document
    {
        Queue::fake();
        $document = $this->documentWithText();
        $this->app->call([new StartDocumentIndexing($document->id), 'handle']);

        return $document->refresh();
    }

    private function draftCount(?string $run = null): int
    {
        return DB::table('document_chunk_drafts')->when($run, fn ($query) => $query->where('run_id', $run))->count();
    }

    public function test_the_stall_delay_is_longer_than_the_longest_normal_silence_of_a_job(): void
    {
        $longest = max((new EmbedDocumentChunks(1, 'run'))->backoff())
            + (int) config('ai.rag.index_job_timeout')
            + (int) config('queue.connections.database.retry_after');

        $this->assertGreaterThan($longest, $this->stalledSeconds());
    }

    public function test_a_stalled_run_fails_with_its_draft_removed_and_can_be_retried(): void
    {
        $document = $this->runningDocument();
        $this->assertGreaterThan(0, $this->draftCount());
        $this->travel($this->stalledSeconds() + 5)->seconds();

        $this->artisan('documents:recover-indexing')->expectsOutputToContain('1 indexation(s) bloquée(s)')->assertSuccessful();

        $document->refresh();
        $this->assertSame(IndexingStatus::Failed, $document->indexing_status);
        $this->assertSame(IndexingFailure::Timeout, $document->indexing_failure);
        $this->assertNull($document->indexing_run);
        $this->assertSame(0, $this->draftCount());
        $this->assertTrue(app(DocumentService::class)->retryIndexing($document), 'Le bouton Réessayer est disponible.');
    }

    public function test_a_run_with_a_recent_sign_of_life_is_left_alone(): void
    {
        $document = $this->runningDocument();
        $this->travel($this->stalledSeconds() - 30)->seconds();

        $this->artisan('documents:recover-indexing')->assertSuccessful();

        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
        $this->assertGreaterThan(0, $this->draftCount());
    }

    public function test_every_batch_is_a_sign_of_life(): void
    {
        $document = $this->runningDocument();
        $this->travel($this->stalledSeconds() - 30)->seconds();
        Queue::fake();
        $this->app->call([new EmbedDocumentChunks($document->id, $document->indexing_run), 'handle']);
        $this->travel(60)->seconds();

        $this->artisan('documents:recover-indexing')->assertSuccessful();

        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
    }

    public function test_a_paused_run_is_not_taken_for_a_stalled_one(): void
    {
        config(['ai.rag.index_pause.max_seconds' => 1800]);
        $document = $this->runningDocument();
        $queue = GenerationQueue::fromConfig();
        $queue->awaitTurn($queue->enter());
        $job = new EmbedDocumentChunks($document->id, $document->indexing_run);
        $job->setJob(\Mockery::mock(Job::class)->shouldReceive('release')->andReturnNull()->getMock());

        // Une pause de 20 minutes, un passage toutes les 10 s : le signe de vie suit.
        for ($elapsed = 0; $elapsed < 1200; $elapsed += 10) {
            $this->travel(10)->seconds();
            DB::table('ai_queue_tickets')->update(['heartbeat_at' => now(), 'started_at' => now()]);
            $this->app->call([$job, 'handle']);
        }

        $this->artisan('documents:recover-indexing')->assertSuccessful();

        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
        $this->assertSame(0, count($this->embeddings->calls()));
    }

    public function test_a_finished_or_failed_document_is_never_touched(): void
    {
        $indexed = Document::factory()->indexed()->create();
        $failed = Document::factory()->create(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::AiUnavailable]);
        $this->travel(7200)->seconds();

        $this->artisan('documents:recover-indexing')->assertSuccessful();

        $this->assertSame(IndexingStatus::Completed, $indexed->refresh()->indexing_status);
        $this->assertSame(IndexingFailure::AiUnavailable, $failed->refresh()->indexing_failure);
    }

    public function test_orphan_drafts_of_an_abandoned_run_are_deleted_but_the_current_run_is_kept(): void
    {
        $document = $this->runningDocument();
        $kept = $this->draftCount($document->indexing_run);
        $this->insertDraft($document, (string) Str::uuid());
        $failed = Document::factory()->create(['indexing_status' => IndexingStatus::Failed]);
        $this->insertDraft($failed, (string) Str::uuid());

        $this->artisan('documents:recover-indexing')->expectsOutputToContain('2 ligne(s) de brouillon orpheline(s)')->assertSuccessful();

        $this->assertSame($kept, $this->draftCount());
        $this->assertSame($kept, $this->draftCount($document->indexing_run));
    }

    public function test_deleting_a_document_leaves_no_draft_behind(): void
    {
        $document = $this->runningDocument();
        $this->assertGreaterThan(0, $this->draftCount());

        $document->delete();

        $this->assertSame(0, $this->draftCount());
    }

    public function test_the_recovery_is_scheduled_every_ten_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'documents:recover-indexing'));

        $this->assertNotNull($event);
        $this->assertSame('*/10 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    private function insertDraft(Document $document, string $run): void
    {
        DB::table('document_chunk_drafts')->insert([
            'document_id' => $document->id, 'user_id' => $document->user_id, 'run_id' => $run, 'position' => 0,
            'content' => 'x', 'start_offset' => 0, 'end_offset' => 1,
        ]);
    }
}
