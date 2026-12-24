<?php

namespace Tests\Feature\Rag;

use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Jobs\ExtractDocumentText;
use App\Jobs\StartDocumentIndexing;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class MaintenanceCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config(['ai.embeddings.model' => 'nomic-embed-text']);
    }

    private function chunkOf(Document $document, string $model): void
    {
        DocumentChunk::factory()->for($document)->create(['embedding_model' => $model]);
    }

    private function started(): array
    {
        return Queue::pushed(StartDocumentIndexing::class)->map(fn (StartDocumentIndexing $job): int => $job->documentId)->sort()->values()->all();
    }

    // documents:index-pending

    public function test_index_pending_queues_extracted_documents_that_were_never_indexed(): void
    {
        $never = Document::factory()->create();
        $indexed = Document::factory()->indexed()->create();
        $failed = Document::factory()->create(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Timeout]);
        $notExtracted = Document::factory()->pending()->create();
        $running = Document::factory()->create(['indexing_status' => IndexingStatus::Processing]);

        $this->artisan('documents:index-pending')->assertSuccessful();

        $this->assertSame([$never->id], $this->started());
        $reserved = $never->refresh();
        $this->assertSame(IndexingStatus::Processing, $reserved->indexing_status);
        $this->assertNotNull($reserved->indexing_run);
        $this->assertSame(IndexingStatus::Completed, $indexed->refresh()->indexing_status);
        $this->assertSame(IndexingStatus::Failed, $failed->refresh()->indexing_status);
        $this->assertSame(IndexingStatus::Pending, $notExtracted->refresh()->indexing_status);
        $this->assertNull($running->refresh()->indexing_run);
    }

    public function test_index_pending_dry_run_writes_nothing_and_prints_only_numbers(): void
    {
        $document = Document::factory()->create(['title' => 'Contrat secret', 'extracted_text' => 'Texte confidentiel']);

        $this->artisan('documents:index-pending --dry-run')
            ->expectsOutputToContain('1 document(s) seraient indexés')
            ->doesntExpectOutputToContain('Contrat secret')
            ->doesntExpectOutputToContain('Texte confidentiel')
            ->assertSuccessful();

        Queue::assertNothingPushed();
        $this->assertSame(IndexingStatus::Pending, $document->refresh()->indexing_status);
        $this->assertNull($document->indexing_run);
    }

    public function test_index_pending_with_nothing_to_do_says_so(): void
    {
        $this->artisan('documents:index-pending')->expectsOutputToContain('Aucun document à traiter.')->assertSuccessful();
    }

    public function test_queueing_is_progressive_and_waits_for_a_free_slot(): void
    {
        Sleep::fake(syncWithCarbon: true);
        $documents = Document::factory()->count(4)->create();
        $maxInFlight = 0;
        Sleep::whenFakingSleep(function () use (&$maxInFlight): void {
            $maxInFlight = max($maxInFlight, Document::query()->where('indexing_status', IndexingStatus::Processing->value)->count());
            Document::query()->where('indexing_status', IndexingStatus::Processing->value)->update(['indexing_status' => IndexingStatus::Completed->value]);
        });

        $this->artisan('documents:index-pending --concurrency=2')->assertSuccessful();

        $this->assertSame($documents->pluck('id')->sort()->values()->all(), $this->started());
        $this->assertSame(2, $maxInFlight, 'Jamais plus de deux documents en cours en même temps.');
        Sleep::assertSlept(fn () => true, 1);
    }

    public function test_the_command_gives_up_when_no_slot_ever_frees_up(): void
    {
        Sleep::fake(syncWithCarbon: true);
        Document::factory()->count(3)->create();

        $this->artisan('documents:index-pending --concurrency=1 --max-wait=10')
            ->expectsOutputToContain('Aucune place ne se libère')
            ->assertFailed();

        $this->assertCount(1, $this->started());
    }

    // documents:reindex

    public function test_reindex_requires_exactly_one_target(): void
    {
        $this->artisan('documents:reindex')->expectsOutputToContain('exactement une cible')->assertExitCode(2);
        $this->artisan('documents:reindex --all --user=1')->expectsOutputToContain('exactement une cible')->assertExitCode(2);
        Queue::assertNothingPushed();
    }

    public function test_reindex_rejects_malformed_or_unknown_identifiers(): void
    {
        $this->artisan('documents:reindex --document=abc')->assertExitCode(2);
        $this->artisan('documents:reindex --user=0')->assertExitCode(2);
        $this->artisan('documents:reindex --user=999999999999999999999')->assertExitCode(2);
        $this->artisan('documents:reindex --user=424242')->expectsOutputToContain('n’existe pas')->assertExitCode(2);
        Queue::assertNothingPushed();
    }

    public function test_a_malformed_identifier_names_what_is_expected_for_each_option(): void
    {
        $this->artisan('documents:reindex --document=abc')->expectsOutputToContain('--document doit être un numéro de document (entier positif).')->assertExitCode(2);
        $this->artisan('documents:reindex --user=abc')->expectsOutputToContain('--user doit être un numéro de compte (entier positif).')->assertExitCode(2);
    }

    public function test_an_unknown_document_is_reported_as_such(): void
    {
        $this->artisan('documents:reindex --document=424242')->expectsOutputToContain('Le document 424242 n’existe pas.')->assertExitCode(2);
        $this->artisan('documents:reextract --document=424242')->expectsOutputToContain('Le document 424242 n’existe pas.')->assertExitCode(2);
    }

    public function test_a_document_left_aside_is_explained(): void
    {
        $running = Document::factory()->create(['indexing_status' => IndexingStatus::Processing]);
        $notExtracted = Document::factory()->pending()->create();
        $current = Document::factory()->indexed()->create(['type' => DocumentType::Pdf]);
        $this->chunkOf($current, 'nomic-embed-text');

        $this->artisan("documents:reindex --document={$running->id}")->expectsOutputToContain("Le document {$running->id} est en cours d’indexation")->assertSuccessful();
        $this->artisan("documents:reextract --document={$running->id}")->expectsOutputToContain("Le document {$running->id} est en cours d’indexation")->assertSuccessful();
        $this->artisan("documents:reindex --document={$notExtracted->id}")->expectsOutputToContain("Le document {$notExtracted->id} n’a pas de texte lu")->assertSuccessful();
        $this->artisan("documents:reindex --document={$current->id} --stale")->expectsOutputToContain("Le document {$current->id} n’a aucun morceau d’un ancien modèle")->assertSuccessful();
        $this->artisan("documents:reextract --document={$current->id} --type=docx")->expectsOutputToContain("Le document {$current->id} n’est pas de type docx")->assertSuccessful();
        $this->assertSame([], $this->started());
    }

    public function test_reindex_document_targets_only_that_document(): void
    {
        $target = Document::factory()->indexed()->create();
        Document::factory()->indexed()->create();

        $this->artisan("documents:reindex --document={$target->id}")->assertSuccessful();

        $this->assertSame([$target->id], $this->started());
        $this->assertSame(IndexingStatus::Processing, $target->refresh()->indexing_status);
        $this->assertNotNull($target->indexed_at, 'Le document reste cherchable pendant la réindexation.');
    }

    public function test_reindex_user_targets_only_that_account(): void
    {
        $user = User::factory()->create();
        $mine = Document::factory()->for($user)->indexed()->count(2)->create();
        Document::factory()->indexed()->create();

        $this->artisan("documents:reindex --user={$user->id}")->assertSuccessful();

        $this->assertSame($mine->pluck('id')->sort()->values()->all(), $this->started());
    }

    public function test_reindex_all_skips_documents_not_extracted_or_already_running(): void
    {
        $indexed = Document::factory()->indexed()->create();
        $failed = Document::factory()->create(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Unknown]);
        Document::factory()->pending()->create();
        Document::factory()->create(['indexing_status' => IndexingStatus::Processing]);

        $this->artisan('documents:reindex --all')->assertSuccessful();

        $this->assertSame(collect([$indexed->id, $failed->id])->sort()->values()->all(), $this->started());
    }

    public function test_reindex_stale_keeps_only_documents_with_an_old_embedding_model(): void
    {
        $current = Document::factory()->indexed()->create();
        $this->chunkOf($current, 'nomic-embed-text');
        $old = Document::factory()->indexed()->create();
        $this->chunkOf($old, 'nomic-embed-text');
        $this->chunkOf($old, 'old-model');
        Document::factory()->indexed()->create();

        $this->artisan('documents:reindex --all --stale')->assertSuccessful();

        $this->assertSame([$old->id], $this->started());
    }

    public function test_reindex_dry_run_with_user_and_stale_writes_nothing(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->indexed()->create();
        $this->chunkOf($document, 'old-model');

        $this->artisan("documents:reindex --user={$user->id} --stale --dry-run")
            ->expectsOutputToContain('1 document(s) seraient réindexés')
            ->assertSuccessful();

        Queue::assertNothingPushed();
        $this->assertSame(IndexingStatus::Completed, $document->refresh()->indexing_status);
    }

    // documents:reextract

    public function test_reextract_resets_the_extraction_and_queues_the_job(): void
    {
        $pdf = Document::factory()->create(['type' => DocumentType::Pdf]);
        $failed = Document::factory()->failed()->create(['type' => DocumentType::Pdf]);

        $this->artisan('documents:reextract --all --type=pdf')->assertSuccessful();

        Queue::assertPushed(ExtractDocumentText::class, 1);
        $this->assertSame(ExtractionStatus::Pending, $pdf->refresh()->extraction_status);
        $this->assertSame(ExtractionStatus::Failed, $failed->refresh()->extraction_status);
    }

    public function test_reextract_filters_by_type_and_user_and_supports_dry_run(): void
    {
        $user = User::factory()->create();
        $pdf = Document::factory()->for($user)->create(['type' => DocumentType::Pdf]);
        $docx = Document::factory()->for($user)->create(['type' => DocumentType::Docx]);
        $other = Document::factory()->create(['type' => DocumentType::Pdf]);

        $this->artisan("documents:reextract --user={$user->id} --type=pdf --dry-run")
            ->expectsOutputToContain('1 document(s) seraient réextraits')
            ->assertSuccessful();
        Queue::assertNothingPushed();

        $this->artisan("documents:reextract --user={$user->id} --type=pdf")->assertSuccessful();

        Queue::assertPushed(ExtractDocumentText::class, fn (ExtractDocumentText $job): bool => $job->document->is($pdf));
        $this->assertSame(ExtractionStatus::Completed, $docx->refresh()->extraction_status);
        $this->assertSame(ExtractionStatus::Completed, $other->refresh()->extraction_status);
    }

    public function test_reextract_leaves_documents_that_are_being_indexed(): void
    {
        $running = Document::factory()->create(['indexing_status' => IndexingStatus::Processing]);
        $idle = Document::factory()->indexed()->create();

        $this->artisan('documents:reextract --all')->assertSuccessful();

        Queue::assertPushed(ExtractDocumentText::class, 1);
        $this->assertSame(ExtractionStatus::Completed, $running->refresh()->extraction_status);
        $this->assertSame(ExtractionStatus::Pending, $idle->refresh()->extraction_status);
    }

    public function test_reextract_restores_the_document_when_the_queue_refuses_the_job(): void
    {
        $document = Document::factory()->create();
        Queue::shouldReceive('push')->andThrow(new \RuntimeException('file indisponible'));
        Queue::shouldReceive('later')->andThrow(new \RuntimeException('file indisponible'));

        $this->artisan('documents:reextract --all')->expectsOutputToContain('1 ignoré(s)')->assertSuccessful();

        $this->assertSame(ExtractionStatus::Completed, $document->refresh()->extraction_status);
    }

    public function test_reextract_rejects_an_unknown_type_and_a_missing_target(): void
    {
        $this->artisan('documents:reextract --all --type=xls')->assertExitCode(2);
        $this->artisan('documents:reextract')->assertExitCode(2);
        Queue::assertNothingPushed();
    }
}
