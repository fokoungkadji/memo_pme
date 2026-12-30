<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentType;
use App\Enums\ExtractionFailure;
use App\Enums\ExtractionStatus;
use App\Events\DocumentTextExtracted;
use App\Jobs\ExtractDocumentText;
use App\Livewire\Documents\UploadDocument;
use App\Models\Document;
use App\Models\User;
use App\Services\TextExtraction\TextExtractionService;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ExtractDocumentTextTest extends TestCase
{
    use RefreshDatabase;
    use UsesDocumentFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
    }

    public function test_uploading_a_document_queues_its_text_extraction(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('contrat.pdf'))
            ->set('title', 'Contrat')
            ->call('save')
            ->assertHasNoErrors();

        $document = $user->documents()->sole();
        $this->assertSame(ExtractionStatus::Pending, $document->extraction_status);
        $this->assertNull($document->extracted_text);
        Queue::assertPushed(ExtractDocumentText::class, fn (ExtractDocumentText $job): bool => $job->document->is($document));
    }

    public function test_an_uploaded_document_is_extracted_once_the_worker_runs_the_job(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('rapport.docx'))
            ->set('title', 'Rapport')
            ->call('save');

        $document = $user->documents()->sole();
        $this->assertSame(ExtractionStatus::Completed, $document->extraction_status);
        $this->assertStringStartsWith("Rapport d’activité 2026\n\nLe chiffre d’affaires", (string) $document->extracted_text);
    }

    /**
     * @return array<string, array{string, DocumentType, string}>
     */
    public static function extractableFiles(): array
    {
        return [
            'texte en Windows-1252' => ['note-windows-1252.txt', DocumentType::Txt, 'congés d’été'],
            'pdf' => ['contrat.pdf', DocumentType::Pdf, 'Contrat de maintenance 2026'],
            'docx' => ['rapport.docx', DocumentType::Docx, "Trimestre | Ventes\nT1 | 40 000 € (estimation)"],
        ];
    }

    #[DataProvider('extractableFiles')]
    public function test_the_job_stores_the_cleaned_text_and_its_word_count(string $fixture, DocumentType $type, string $expected): void
    {
        Event::fake([DocumentTextExtracted::class]);
        $document = $this->pendingDocument($fixture, $type);

        ExtractDocumentText::dispatch($document);

        $document->refresh();
        $this->assertSame(ExtractionStatus::Completed, $document->extraction_status);
        $this->assertStringContainsString($expected, (string) $document->extracted_text);
        $this->assertGreaterThan(0, $document->word_count);
        $this->assertNotNull($document->extracted_at);
        $this->assertNull($document->extraction_failure);
        Event::assertDispatched(DocumentTextExtracted::class, fn (DocumentTextExtracted $event): bool => $event->document->is($document));
    }

    public function test_the_job_stores_the_date_found_at_the_start_of_the_text(): void
    {
        $document = $this->pendingTextDocument("Note de service\n\nValmorin, le 9 mars 2026.\n\nLe plafond des repas passe à 28 euros.");

        ExtractDocumentText::dispatch($document);

        $this->assertSame('2026-03-09', $document->refresh()->detected_date?->toDateString());
        $this->assertNull($document->user_date);
    }

    public function test_a_text_without_any_date_leaves_the_found_date_empty(): void
    {
        $document = $this->pendingTextDocument('Règlement intérieur sans date.');

        ExtractDocumentText::dispatch($document);

        $this->assertNull($document->refresh()->detected_date);
    }

    public function test_a_new_extraction_replaces_the_found_date_but_never_the_date_entered_by_the_user(): void
    {
        $document = $this->pendingTextDocument('Règlement intérieur, sans date cette fois.');
        $document->forceFill(['detected_date' => '2020-01-01', 'user_date' => '2025-05-05'])->save();

        ExtractDocumentText::dispatch($document);

        $document->refresh();
        $this->assertNull($document->detected_date);
        $this->assertSame('2025-05-05', $document->user_date?->toDateString());
    }

    public function test_a_scanned_pdf_fails_with_a_clear_reason_and_the_details_go_to_the_log(): void
    {
        Event::fake([DocumentTextExtracted::class]);
        $logged = $this->captureLogs();
        $document = $this->pendingDocument('scan.pdf', DocumentType::Pdf);

        ExtractDocumentText::dispatch($document);

        $document->refresh();
        $this->assertSame(ExtractionStatus::Failed, $document->extraction_status);
        $this->assertSame(ExtractionFailure::ScannedPdf, $document->extraction_failure);
        $this->assertNull($document->extracted_text);
        $this->assertSame('Ce PDF semble être une image scannée : le texte n’a pas pu être lu. Déposez une version dont le texte peut être sélectionné.', $document->extraction_failure->message());
        Event::assertNotDispatched(DocumentTextExtracted::class);

        $this->assertCount(1, $logged);
        $this->assertSame('warning', $logged[0]->level);
        $this->assertSame($document->id, $logged[0]->context['document_id']);
        $this->assertSame('scanned_pdf', $logged[0]->context['failure']);
    }

    public function test_a_corrupted_file_fails_and_keeps_the_technical_error_in_the_log_only(): void
    {
        $logged = $this->captureLogs();
        $document = $this->pendingDocument('corrompu.pdf', DocumentType::Pdf);

        ExtractDocumentText::dispatch($document);

        $document->refresh();
        $this->assertSame(ExtractionStatus::Failed, $document->extraction_status);
        $this->assertSame(ExtractionFailure::Corrupted, $document->extraction_failure);
        $this->assertNotSame('', $logged[0]->context['error']);
    }

    public function test_an_unexpected_error_marks_the_document_as_failed(): void
    {
        $this->mock(TextExtractionService::class)
            ->shouldReceive('extract')
            ->andThrow(new RuntimeException('panne inattendue'));
        $document = $this->pendingDocument('procedure.txt', DocumentType::Txt);

        try {
            ExtractDocumentText::dispatch($document);
            $this->fail('L’exception aurait dû remonter jusqu’à la file.');
        } catch (RuntimeException $exception) {
            $this->assertSame('panne inattendue', $exception->getMessage());
        }

        $document->refresh();
        $this->assertSame(ExtractionStatus::Failed, $document->extraction_status);
        $this->assertSame(ExtractionFailure::Unknown, $document->extraction_failure);
    }

    public function test_a_job_that_runs_out_of_time_marks_the_document_as_failed(): void
    {
        $document = $this->pendingDocument('procedure.txt', DocumentType::Txt);
        $document->forceFill(['extraction_status' => ExtractionStatus::Processing])->save();

        (new ExtractDocumentText($document))->failed(new TimeoutExceededException('délai dépassé'));

        $document->refresh();
        $this->assertSame(ExtractionStatus::Failed, $document->extraction_status);
        $this->assertSame(ExtractionFailure::Timeout, $document->extraction_failure);
    }

    public function test_a_worker_that_died_during_the_extraction_marks_the_document_as_too_heavy(): void
    {
        $document = $this->pendingDocument('procedure.txt', DocumentType::Txt);
        $document->forceFill(['extraction_status' => ExtractionStatus::Processing])->save();

        // Ce que la file transmet quand le worker est mort (mémoire épuisée) pendant le seul essai.
        (new ExtractDocumentText($document))->failed(new MaxAttemptsExceededException('trop d’essais'));

        $document->refresh();
        $this->assertSame(ExtractionStatus::Failed, $document->extraction_status);
        $this->assertSame(ExtractionFailure::ResourceLimit, $document->extraction_failure);
        $this->assertFalse(ExtractionFailure::ResourceLimit->canBeRetried());
    }

    public function test_an_upload_is_kept_when_the_extraction_cannot_be_queued(): void
    {
        Exceptions::fake();
        config(['queue.default' => 'file-inexistante']);
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->set('title', 'Procédure')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(ExtractionStatus::Pending, $user->documents()->sole()->extraction_status);
        Exceptions::assertReported(InvalidArgumentException::class);
    }

    public function test_the_job_limits_its_running_time_and_is_not_retried_automatically(): void
    {
        $job = new ExtractDocumentText(Document::factory()->create());

        $this->assertSame(config('documents.extraction.timeout_seconds'), $job->timeout);
        $this->assertLessThan(config('queue.connections.database.retry_after'), $job->timeout);
        $this->assertSame(1, $job->tries);
        $this->assertTrue($job->failOnTimeout);
        $this->assertTrue($job->deleteWhenMissingModels);
    }

    public function test_a_document_that_is_no_longer_pending_is_left_untouched(): void
    {
        $document = Document::factory()->create([
            'extraction_status' => ExtractionStatus::Completed,
            'extracted_text' => 'Texte déjà extrait',
        ]);

        ExtractDocumentText::dispatch($document);

        $document->refresh();
        $this->assertSame(ExtractionStatus::Completed, $document->extraction_status);
        $this->assertSame('Texte déjà extrait', $document->extracted_text);
    }

    public function test_a_document_deleted_before_the_job_runs_is_simply_skipped(): void
    {
        $document = $this->pendingDocument('procedure.txt', DocumentType::Txt);
        $job = new ExtractDocumentText($document);
        $document->delete();

        dispatch($job);

        $this->assertDatabaseCount('documents', 0);
    }

    public function test_the_extract_pending_command_queues_only_pending_documents(): void
    {
        Queue::fake();
        $pending = Document::factory()->pending()->create(['updated_at' => now()->subHour()]);
        Document::factory()->pending()->create(); // tout juste déposé : son job est encore dans la file
        Document::factory()->create();
        Document::factory()->failed(ExtractionFailure::Corrupted)->create();

        $this->artisan('documents:extract-pending')
            ->expectsOutputToContain('1 document')
            ->assertSuccessful();

        Queue::assertPushed(ExtractDocumentText::class, 1);
        Queue::assertPushed(ExtractDocumentText::class, fn (ExtractDocumentText $job): bool => $job->document->is($pending));
    }

    public function test_the_extract_pending_command_also_restarts_documents_stuck_in_processing(): void
    {
        Queue::fake();
        $stuck = Document::factory()->create(['extraction_status' => ExtractionStatus::Processing]);
        $stuck->forceFill(['updated_at' => now()->subHour()])->saveQuietly();
        $running = Document::factory()->create(['extraction_status' => ExtractionStatus::Processing]);

        $this->artisan('documents:extract-pending')->assertSuccessful();

        $this->assertSame(ExtractionStatus::Pending, $stuck->refresh()->extraction_status);
        $this->assertSame(ExtractionStatus::Processing, $running->refresh()->extraction_status);
        Queue::assertPushed(ExtractDocumentText::class, 1);
        Queue::assertPushed(ExtractDocumentText::class, fn (ExtractDocumentText $job): bool => $job->document->is($stuck));
    }

    public function test_the_extract_pending_command_runs_on_a_schedule(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('documents:extract-pending')
            ->assertSuccessful();
    }

    private function pendingDocument(string $fixture, DocumentType $type): Document
    {
        $path = 'fichier-'.$fixture;
        Storage::disk('documents')->put($path, (string) file_get_contents(base_path('tests/Fixtures/documents/'.$fixture)));

        return Document::factory()->pending()->create([
            'file_path' => $path,
            'type' => $type,
        ]);
    }

    private function pendingTextDocument(string $text): Document
    {
        $path = 'fichier-'.bin2hex(random_bytes(4)).'.txt';
        Storage::disk('documents')->put($path, $text);

        return Document::factory()->pending()->create(['file_path' => $path, 'type' => DocumentType::Txt]);
    }

    /**
     * @return ArrayObject<int, MessageLogged>
     */
    private function captureLogs(): ArrayObject
    {
        /** @var ArrayObject<int, MessageLogged> $logged */
        $logged = new ArrayObject;
        Event::listen(MessageLogged::class, function (MessageLogged $event) use ($logged): void {
            $logged[] = $event;
        });

        return $logged;
    }
}
