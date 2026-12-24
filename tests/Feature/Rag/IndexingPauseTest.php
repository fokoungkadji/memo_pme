<?php

namespace Tests\Feature\Rag;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiInvalidResponseException;
use App\Ai\Queue\GenerationQueue;
use App\Enums\IndexingStatus;
use App\Jobs\EmbedDocumentChunks;
use App\Jobs\StartDocumentIndexing;
use App\Models\Document;
use App\Services\Rag\IndexingPause;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;

class IndexingPauseTest extends IndexingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.rag.index_pause.enabled' => true,
            'ai.rag.index_pause.delay_seconds' => 10,
            'ai.rag.index_pause.max_seconds' => 600,
        ]);
    }

    /**
     * @return array{Document, EmbedDocumentChunks}
     */
    private function startedRun(): array
    {
        Queue::fake();
        $document = $this->documentWithText();
        $start = new StartDocumentIndexing($document->id);
        $this->app->call([$start, 'handle']);

        return [$document, new EmbedDocumentChunks($document->id, $start->run)];
    }

    private function questionInProgress(): void
    {
        $queue = GenerationQueue::fromConfig();
        $queue->awaitTurn($queue->enter());
    }

    private function questionWaiting(): void
    {
        $queue = GenerationQueue::fromConfig();
        $this->questionInProgress();
        $queue->enter();
    }

    private function expectRelease(EmbedDocumentChunks $job, int $seconds): void
    {
        $queueJob = Mockery::mock(Job::class);
        $queueJob->shouldReceive('release')->once()->with($seconds);
        $job->setJob($queueJob);
    }

    private function expectNoRelease(EmbedDocumentChunks $job): void
    {
        $queueJob = Mockery::mock(Job::class);
        $queueJob->shouldReceive('release')->never();
        $job->setJob($queueJob);
    }

    public function test_a_batch_is_released_while_a_question_is_in_progress(): void
    {
        [$document, $job] = $this->startedRun();
        $this->questionInProgress();
        $this->expectRelease($job, 10);

        $this->app->call([$job, 'handle']);

        $this->assertSame(0, count($this->embeddings->calls()));
        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
        $this->assertSame(0, (int) $document->indexing_processed);
    }

    public function test_a_batch_is_released_while_a_question_is_waiting(): void
    {
        [, $job] = $this->startedRun();
        $this->questionWaiting();
        $this->expectRelease($job, 10);

        $this->app->call([$job, 'handle']);

        $this->assertSame(0, count($this->embeddings->calls()));
    }

    public function test_the_batch_runs_at_once_when_nobody_is_asking_a_question(): void
    {
        [$document, $job] = $this->startedRun();
        $this->expectNoRelease($job);

        $this->app->call([$job, 'handle']);

        $this->assertSame(1, count($this->embeddings->calls()));
        $this->assertSame(2, (int) $document->refresh()->indexing_processed);
    }

    public function test_the_batch_runs_again_after_the_maximum_pause_even_if_the_chat_is_busy(): void
    {
        [$document, $job] = $this->startedRun();
        $this->questionInProgress();
        $this->expectRelease($job, 10);
        $this->app->call([$job, 'handle']);

        $this->travel(601)->seconds();
        $this->questionInProgress();
        $this->expectNoRelease($job);
        $this->app->call([$job, 'handle']);

        $this->assertSame(1, count($this->embeddings->calls()));
        $this->assertSame(2, (int) $document->refresh()->indexing_processed);
    }

    public function test_a_pause_does_not_count_as_an_error_or_a_failure(): void
    {
        [$document, $job] = $this->startedRun();
        $this->questionInProgress();
        $this->expectRelease($job, 10);

        $this->app->call([$job, 'handle']);

        $this->assertSame(0, $job->tries, 'Les essais restent illimités : pause sans tentative consommée.');
        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
        $this->assertNull($document->indexing_failure);
        $this->assertGreaterThan(0, DB::table('document_chunk_drafts')->where('run_id', $job->run)->count());
    }

    public function test_the_pause_can_be_switched_off(): void
    {
        config(['ai.rag.index_pause.enabled' => false]);
        [, $job] = $this->startedRun();
        $this->questionInProgress();
        $this->expectNoRelease($job);

        $this->app->call([$job, 'handle']);

        $this->assertSame(1, count($this->embeddings->calls()));
    }

    public function test_the_start_job_is_never_paused(): void
    {
        Queue::fake();
        $document = $this->documentWithText();
        $this->questionInProgress();

        $this->app->call([new StartDocumentIndexing($document->id), 'handle']);

        $this->assertGreaterThan(0, (int) $document->refresh()->indexing_total);
        Queue::assertPushed(EmbedDocumentChunks::class);
    }

    public function test_the_paused_state_is_exposed_for_the_interface(): void
    {
        [, $job] = $this->startedRun();
        $pause = $this->app->make(IndexingPause::class);
        $this->assertFalse($pause->isPaused($job->run));

        $this->questionInProgress();
        $this->expectRelease($job, 10);
        $this->app->call([$job, 'handle']);

        $this->assertTrue($pause->isPaused($job->run));
        $this->assertFalse($pause->isPaused('another-run'));

        $this->travel(601)->seconds();
        $this->assertFalse($pause->isPaused($job->run), 'Après la pause maximale, l’indexation reprend : plus « en pause ».');
    }

    public function test_the_paused_state_is_cleared_when_the_chat_is_free_again(): void
    {
        [, $job] = $this->startedRun();
        $pause = $this->app->make(IndexingPause::class);
        $this->questionInProgress();
        $this->expectRelease($job, 10);
        $this->app->call([$job, 'handle']);

        DB::table('ai_queue_tickets')->delete();
        $this->expectNoRelease($job);
        $this->app->call([$job, 'handle']);

        $this->assertFalse($pause->isPaused($job->run));
    }

    public function test_the_paused_state_is_cleared_when_the_run_is_published(): void
    {
        [$document, $job] = $this->startedRun();
        $pause = $this->app->make(IndexingPause::class);
        $this->questionInProgress();
        $this->expectRelease($job, 10);
        $this->app->call([$job, 'handle']);
        DB::table('ai_queue_tickets')->delete();
        $this->expectNoRelease($job);
        Queue::fake();

        for ($i = 0; $i < 10 && $document->refresh()->indexing_status !== IndexingStatus::Completed; $i++) {
            $this->app->call([$job, 'handle']);
        }

        $this->assertSame(IndexingStatus::Completed, $document->indexing_status);
        $this->assertFalse($pause->isPaused($job->run));
    }

    public function test_a_replaced_run_is_not_paused_and_leaves_no_state(): void
    {
        [$document, $job] = $this->startedRun();
        $this->questionInProgress();
        $document->forceFill(['indexing_run' => (string) Str::uuid()])->save();
        $this->expectNoRelease($job);

        $this->app->call([$job, 'handle']);

        $this->assertFalse($this->app->make(IndexingPause::class)->isPaused($job->run));
        $this->assertSame(0, count($this->embeddings->calls()), 'Le passage remplacé s’arrête sans appeler le modèle.');
    }

    public function test_a_definitive_error_clears_the_paused_state(): void
    {
        [, $job] = $this->startedRun();
        $pause = $this->app->make(IndexingPause::class);
        $this->questionInProgress();
        $this->expectRelease($job, 10);
        $this->app->call([$job, 'handle']);
        $this->assertTrue($pause->isPaused($job->run));
        DB::table('ai_queue_tickets')->delete();
        $this->app->instance(EmbeddingGenerator::class, new FailingEmbeddings($this->embeddings, failOnCall: 1, exception: AiInvalidResponseException::wrongDimension('fake', 768, 512)));
        $this->expectNoRelease($job);

        $this->app->call([$job, 'handle']);

        $this->assertFalse($pause->isPaused($job->run));
    }

    public function test_a_failing_snapshot_does_not_block_the_indexing(): void
    {
        [, $job] = $this->startedRun();
        $this->expectNoRelease($job);
        DB::beforeExecuting(function (string $query): void {
            if (str_contains($query, 'ai_queue_tickets')) {
                throw new RuntimeException('Table de la file illisible.');
            }
        });

        $this->app->call([$job, 'handle']);

        $this->assertSame(1, count($this->embeddings->calls()));
    }

    public function test_the_maximum_pause_stays_below_the_job_lifetime(): void
    {
        $this->assertLessThanOrEqual(1800, (int) config('ai.rag.index_pause.max_seconds'));
        $this->assertLessThanOrEqual(120, (int) config('ai.rag.index_pause.delay_seconds'));
    }
}
