<?php

namespace Tests\Feature\Rag;

use App\Ai\Queue\GenerationQueue;
use App\Enums\DocumentStage;
use App\Jobs\EmbedDocumentChunks;
use App\Jobs\StartDocumentIndexing;
use App\Models\Document;
use App\Models\User;
use App\Services\Rag\DocumentProgressResolver;
use App\Services\Rag\IndexingTimer;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Mockery;

class IndexingTimerTest extends IndexingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-24 12:00:00');
        config(['ai.rag.index_pause.enabled' => true, 'ai.rag.index_pause.delay_seconds' => 10, 'ai.rag.index_pause.max_seconds' => 600]);
    }

    /**
     * @return array{Document, string}
     */
    private function startedRun(): array
    {
        Queue::fake();
        $document = $this->documentWithText();
        $start = new StartDocumentIndexing($document->id);
        $this->app->call([$start, 'handle']);

        return [$document, $start->run];
    }

    /**
     * Une question du chat est en cours : le prochain lot se met en pause.
     */
    private function runBatchDuringAQuestion(Document $document, string $run): void
    {
        $queue = GenerationQueue::fromConfig();
        $queue->awaitTurn($queue->enter());

        $queueJob = Mockery::mock(Job::class);
        $queueJob->shouldReceive('release')->once();
        $job = new EmbedDocumentChunks($document->id, $run);
        $job->setJob($queueJob);
        $this->app->call([$job, 'handle']);
    }

    public function test_the_start_time_is_recorded_when_the_calculations_begin(): void
    {
        [, $run] = $this->startedRun();

        $this->assertSame(now()->getTimestamp(), app(IndexingTimer::class)->startedAt($run));
    }

    public function test_an_unknown_run_has_no_start_time(): void
    {
        $this->assertNull(app(IndexingTimer::class)->startedAt('inconnu'));
    }

    public function test_a_pause_forgets_the_start_time_so_that_no_estimate_is_given(): void
    {
        [$document, $run] = $this->startedRun();

        $this->runBatchDuringAQuestion($document, $run);

        $this->assertNull(app(IndexingTimer::class)->startedAt($run));
    }

    public function test_the_resolver_reports_the_pause_of_the_current_run(): void
    {
        [$document, $run] = $this->startedRun();
        $resolver = app(DocumentProgressResolver::class);

        $this->assertSame(DocumentStage::Indexing, $resolver->for($document->fresh())->stage);

        $this->runBatchDuringAQuestion($document, $run);

        $this->assertSame(DocumentStage::IndexingPaused, $resolver->for($document->fresh())->stage);
    }

    public function test_the_resolver_needs_no_cache_for_a_settled_document(): void
    {
        $document = Document::factory()->for(User::factory()->create())->indexed()->create();

        $progress = app(DocumentProgressResolver::class)->for($document);

        $this->assertSame(DocumentStage::Ready, $progress->stage);
        $this->assertTrue($progress->isUsableByAssistant);
    }
}
