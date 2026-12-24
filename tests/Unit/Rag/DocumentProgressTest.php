<?php

namespace Tests\Unit\Rag;

use App\Enums\DocumentStage;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Support\DocumentProgress;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DocumentProgressTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.rag.index_chunks_per_job' => 4]);
        Carbon::setTestNow('2026-12-24 12:00:00');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function document(array $attributes = []): Document
    {
        return Document::unguarded(fn (): Document => new Document([
            'extraction_status' => ExtractionStatus::Completed,
            'indexing_status' => IndexingStatus::Pending,
            'indexing_processed' => 0,
            ...$attributes,
        ]));
    }

    public function test_each_state_maps_to_one_stage(): void
    {
        $cases = [
            [['extraction_status' => ExtractionStatus::Pending], DocumentStage::AwaitingExtraction],
            [['extraction_status' => ExtractionStatus::Processing], DocumentStage::Extracting],
            [['extraction_status' => ExtractionStatus::Failed], DocumentStage::ExtractionFailed],
            [[], DocumentStage::AwaitingIndexing],
            [['indexing_status' => IndexingStatus::Processing, 'indexing_total' => 100], DocumentStage::Indexing],
            [['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Timeout], DocumentStage::IndexingFailed],
            [['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()], DocumentStage::Ready],
        ];

        foreach ($cases as [$attributes, $stage]) {
            $this->assertSame($stage, DocumentProgress::for($this->document($attributes))->stage, $stage->name);
        }
    }

    public function test_a_paused_run_is_reported_as_paused_only_while_indexing(): void
    {
        $indexing = $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_total' => 50]);
        $ready = $this->document(['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]);

        $this->assertSame(DocumentStage::IndexingPaused, DocumentProgress::for($indexing, paused: true)->stage);
        $this->assertSame(DocumentStage::Ready, DocumentProgress::for($ready, paused: true)->stage);
    }

    public function test_the_document_is_usable_by_the_assistant_only_when_indexed_at_is_set(): void
    {
        $this->assertFalse(DocumentProgress::for($this->document())->isUsableByAssistant);
        $this->assertFalse(DocumentProgress::for($this->document(['indexing_status' => IndexingStatus::Completed]))->isUsableByAssistant);
        $this->assertTrue(DocumentProgress::for($this->document(['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]))->isUsableByAssistant);
    }

    public function test_a_completed_status_without_indexed_at_is_not_ready(): void
    {
        $progress = DocumentProgress::for($this->document(['indexing_status' => IndexingStatus::Completed]));

        $this->assertNotSame(DocumentStage::Ready, $progress->stage);
    }

    public function test_an_indexed_document_being_reindexed_stays_usable(): void
    {
        $progress = DocumentProgress::for($this->document([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 10,
            'indexing_total' => 40,
            'indexed_at' => now()->subDay(),
        ]));

        $this->assertTrue($progress->isUsableByAssistant);
        $this->assertTrue($progress->isReindexing);
        $this->assertSame(DocumentStage::Indexing, $progress->stage);
    }

    public function test_a_first_indexation_is_not_a_reindexation(): void
    {
        $progress = DocumentProgress::for($this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_total' => 40]));

        $this->assertFalse($progress->isReindexing);
    }

    public function test_progress_is_in_progress_only_while_something_runs(): void
    {
        $running = [
            ['extraction_status' => ExtractionStatus::Pending],
            ['extraction_status' => ExtractionStatus::Processing],
            ['indexing_status' => IndexingStatus::Pending, 'extracted_at' => now()->subMinute()],
            ['indexing_status' => IndexingStatus::Processing],
        ];
        $settled = [
            ['extraction_status' => ExtractionStatus::Failed],
            ['indexing_status' => IndexingStatus::Failed],
            ['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()],
        ];

        foreach ($running as $attributes) {
            $this->assertTrue(DocumentProgress::for($this->document($attributes))->isInProgress(), json_encode($attributes) ?: '');
        }

        foreach ($settled as $attributes) {
            $this->assertFalse(DocumentProgress::for($this->document($attributes))->isInProgress(), json_encode($attributes) ?: '');
        }
    }

    public function test_a_recently_extracted_document_waiting_for_indexing_is_watched(): void
    {
        config(['documents.indexing.watch_minutes' => 10]);

        $progress = DocumentProgress::for($this->document(['extracted_at' => now()->subMinutes(9)]));

        $this->assertSame(DocumentStage::AwaitingIndexing, $progress->stage);
        $this->assertTrue($progress->isInProgress());
    }

    public function test_an_old_document_still_waiting_for_indexing_is_no_longer_watched(): void
    {
        config(['documents.indexing.watch_minutes' => 10]);

        $progress = DocumentProgress::for($this->document(['extracted_at' => now()->subMinutes(11)]));

        $this->assertSame(DocumentStage::AwaitingIndexing, $progress->stage);
        $this->assertFalse($progress->isInProgress());
    }

    public function test_a_document_waiting_for_indexing_without_extraction_date_is_not_watched(): void
    {
        $this->assertFalse(DocumentProgress::for($this->document(['extracted_at' => null]))->isInProgress());
    }

    public function test_the_watch_window_is_configurable(): void
    {
        $document = $this->document(['extracted_at' => now()->subMinutes(30)]);

        config(['documents.indexing.watch_minutes' => 10]);
        $this->assertFalse(DocumentProgress::for($document)->isInProgress());

        config(['documents.indexing.watch_minutes' => 60]);
        $this->assertTrue(DocumentProgress::for($document)->isInProgress());
    }

    public function test_an_empty_environment_variable_keeps_the_default_window(): void
    {
        putenv('DOCUMENT_INDEXING_WATCH_MINUTES=');

        try {
            $this->assertSame(10, (require config_path('documents.php'))['indexing']['watch_minutes']);
        } finally {
            putenv('DOCUMENT_INDEXING_WATCH_MINUTES');
        }
    }

    public function test_a_run_in_progress_is_watched_whatever_the_age_of_the_extraction(): void
    {
        $document = $this->document([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_total' => 40,
            'extracted_at' => now()->subDays(3),
        ]);

        $this->assertTrue(DocumentProgress::for($document)->isInProgress());
    }

    public function test_percent_and_counts_come_from_the_chunks(): void
    {
        $progress = DocumentProgress::for($this->document([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 40,
            'indexing_total' => 179,
        ]));

        $this->assertSame(40, $progress->processed);
        $this->assertSame(179, $progress->total);
        $this->assertSame(22, $progress->percent);
    }

    public function test_percent_is_unknown_until_the_text_is_split(): void
    {
        $progress = DocumentProgress::for($this->document(['indexing_status' => IndexingStatus::Processing]));

        $this->assertNull($progress->percent);
        $this->assertNull($progress->total);
    }

    public function test_percent_never_reaches_one_hundred_before_publication(): void
    {
        $progress = DocumentProgress::for($this->document([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 179,
            'indexing_total' => 179,
        ]));

        $this->assertSame(99, $progress->percent);
    }

    public function test_the_estimate_is_given_when_the_rate_is_measurable(): void
    {
        $document = $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 40, 'indexing_total' => 160]);

        $progress = DocumentProgress::for($document, startedAt: now()->getTimestamp() - 40);

        // 40 morceaux en 40 s, 120 restants : 120 s.
        $this->assertSame(120, $progress->estimatedSecondsRemaining);
    }

    public function test_no_estimate_without_a_start_time(): void
    {
        $document = $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 40, 'indexing_total' => 160]);

        $this->assertNull(DocumentProgress::for($document)->estimatedSecondsRemaining);
    }

    public function test_no_estimate_when_too_few_chunks_are_done(): void
    {
        // Moins de 3 lots (3 × 4 morceaux) : la cadence n'est pas mesurée.
        $document = $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 8, 'indexing_total' => 160]);

        $this->assertNull(DocumentProgress::for($document, startedAt: now()->getTimestamp() - 60)->estimatedSecondsRemaining);
    }

    public function test_no_estimate_when_too_little_time_has_passed(): void
    {
        $document = $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 40, 'indexing_total' => 160]);

        $this->assertNull(DocumentProgress::for($document, startedAt: now()->getTimestamp() - 5)->estimatedSecondsRemaining);
    }

    public function test_no_estimate_while_paused_or_unreasonably_long(): void
    {
        $document = $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 40, 'indexing_total' => 160]);
        $slow = $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 12, 'indexing_total' => 100000]);

        $this->assertNull(DocumentProgress::for($document, paused: true, startedAt: now()->getTimestamp() - 40)->estimatedSecondsRemaining);
        $this->assertNull(DocumentProgress::for($slow, startedAt: now()->getTimestamp() - 60)->estimatedSecondsRemaining);
    }

    public function test_failure_message_is_the_french_cause_message(): void
    {
        $progress = DocumentProgress::for($this->document([
            'indexing_status' => IndexingStatus::Failed,
            'indexing_failure' => IndexingFailure::Timeout,
        ]));

        $this->assertSame(IndexingFailure::Timeout->message(), $progress->failureMessage);
    }
}
