<?php

namespace Tests\Feature\Documents;

use App\Enums\ExtractionFailure;
use App\Enums\ExtractionStatus;
use App\Jobs\ExtractDocumentText;
use App\Livewire\Documents\DocumentIndex;
use App\Livewire\Documents\ShowDocument;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ExtractionStatusPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_detail_page_shows_a_preview_and_the_word_count_once_extracted(): void
    {
        $user = User::factory()->create();
        // Indexé : sans quoi la page se rafraîchirait en attendant l'indexation (surveillance de 10 minutes).
        $document = Document::factory()->for($user)->indexed()->create([
            'extracted_text' => "Procédure d’accueil.\n\nRemettre le badge.",
            'word_count' => 1234,
        ]);

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertSee('Texte prêt')
            ->assertSee('Procédure d’accueil.')
            ->assertSee('Remettre le badge.')
            ->assertSee("1\u{00A0}234 mots")
            ->assertDontSee('wire:poll', false);
    }

    public function test_the_preview_is_escaped(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([
            'extracted_text' => 'Attention <script>alert(1)</script> fin',
        ]);

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }

    public function test_the_preview_only_shows_the_first_lines(): void
    {
        config(['documents.extraction.preview_lines' => 3]);
        $user = User::factory()->create();
        $lines = array_map(fn (int $i): string => "Ligne numéro {$i}", range(1, 10));
        $document = Document::factory()->for($user)->create(['extracted_text' => implode("\n", $lines)]);

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertSee('Ligne numéro 3')
            ->assertDontSee('Ligne numéro 4');
    }

    public function test_the_detail_page_refreshes_itself_while_the_extraction_runs(): void
    {
        $user = User::factory()->create();

        foreach ([ExtractionStatus::Pending, ExtractionStatus::Processing] as $status) {
            $document = Document::factory()->for($user)->create([
                'extraction_status' => $status,
                'extracted_text' => null,
            ]);

            $this->actingAs($user)
                ->get(route('documents.show', $document))
                ->assertSee('wire:poll', false)
                ->assertSee($status->label())
                ->assertDontSee('Réessayer');
        }
    }

    public function test_the_detail_page_does_not_load_the_whole_text(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();
        $queries = $this->recordQueries();

        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        $documentQueries = array_filter($queries->getArrayCopy(), fn (string $sql): bool => str_contains($sql, 'from `documents`'));
        $this->assertNotEmpty($documentQueries);
        foreach ($documentQueries as $sql) {
            $this->assertStringNotContainsString('select *', $sql);
            // Seul l'aperçu lit le texte, et seulement son début.
            if (str_contains($sql, 'extracted_text')) {
                $this->assertStringContainsStringIgnoringCase('substring(', $sql);
            }
        }
    }

    public function test_a_failed_extraction_shows_a_simple_message_and_a_retry_button(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->failed(ExtractionFailure::Corrupted)->create();

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertSee('Échec')
            ->assertSee(ExtractionFailure::Corrupted->message())
            ->assertSee('Réessayer')
            ->assertDontSee('wire:poll', false);
    }

    public function test_a_scanned_or_protected_pdf_says_what_to_do_and_offers_no_retry(): void
    {
        $user = User::factory()->create();

        foreach ([ExtractionFailure::ScannedPdf, ExtractionFailure::ProtectedPdf] as $failure) {
            $document = Document::factory()->for($user)->failed($failure)->create();

            $this->actingAs($user)
                ->get(route('documents.show', $document))
                ->assertSee($failure->message())
                ->assertSee('Déposez une version')
                ->assertDontSee('Réessayer');
        }
    }

    public function test_a_document_too_heavy_to_read_cannot_be_retried(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->failed(ExtractionFailure::ResourceLimit)->create();

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertSee(ExtractionFailure::ResourceLimit->message())
            ->assertDontSee('Réessayer');

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('retryExtraction');

        $this->assertSame(ExtractionStatus::Failed, $document->refresh()->extraction_status);
        Queue::assertNothingPushed();
    }

    public function test_the_owner_can_retry_a_failed_extraction(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->failed(ExtractionFailure::Corrupted)->create();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('retryExtraction')
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame(ExtractionStatus::Pending, $document->extraction_status);
        $this->assertNull($document->extraction_failure);
        Queue::assertPushed(ExtractDocumentText::class, fn (ExtractDocumentText $job): bool => $job->document->is($document));
    }

    public function test_a_retried_extraction_is_written_to_the_activity_log(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->failed(ExtractionFailure::Corrupted)->create();

        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id])->call('retryExtraction');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'document.extraction_retried',
            'subject_type' => 'document',
            'subject_id' => $document->id,
        ]);
    }

    public function test_an_extraction_that_has_not_failed_cannot_be_restarted(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['extracted_text' => 'Déjà prêt']);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('retryExtraction');

        $this->assertSame(ExtractionStatus::Completed, $document->refresh()->extraction_status);
        Queue::assertNothingPushed();
    }

    public function test_retries_are_rate_limited(): void
    {
        Queue::fake();
        config(['documents.extraction.retries_per_minute' => 2]);
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->failed(ExtractionFailure::Corrupted)->create();
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        for ($i = 0; $i < 2; $i++) {
            $component->call('retryExtraction')->assertHasNoErrors();
            $document->refresh()->forceFill(['extraction_status' => ExtractionStatus::Failed])->save();
        }

        $component->call('retryExtraction')->assertHasErrors('extraction');
        $this->assertSame(ExtractionStatus::Failed, $document->refresh()->extraction_status);
        Queue::assertPushed(ExtractDocumentText::class, 2);
    }

    public function test_a_user_cannot_retry_the_extraction_of_another_users_document(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $document = Document::factory()->for($owner)->failed(ExtractionFailure::Corrupted)->create();
        $component = Livewire::actingAs($owner)->test(ShowDocument::class, ['document' => $document->id]);

        $document->forceFill(['user_id' => User::factory()->create()->id])->save();

        $component->call('retryExtraction')->assertNotFound();
        $this->assertSame(ExtractionStatus::Failed, $document->refresh()->extraction_status);
        Queue::assertNothingPushed();
    }

    public function test_another_user_cannot_open_the_document_to_retry_it(): void
    {
        $document = Document::factory()->failed(ExtractionFailure::Corrupted)->create();

        $this->actingAs(User::factory()->create())
            ->get(route('documents.show', $document))
            ->assertNotFound();
    }

    public function test_a_deactivated_account_cannot_retry_an_extraction(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->failed(ExtractionFailure::Corrupted)->create();
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        $user->forceFill(['is_active' => false])->save();

        $component->call('retryExtraction')->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_the_list_shows_the_status_of_each_document(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->indexed()->create(['title' => 'Prêt']);
        Document::factory()->for($user)->failed(ExtractionFailure::ScannedPdf)->create(['title' => 'Raté']);

        $this->actingAs($user)
            ->get(route('documents.index'))
            ->assertSee('Prêt pour l’assistant')
            ->assertSee('Échec de la lecture')
            ->assertDontSee('wire:poll', false);
    }

    public function test_the_list_refreshes_itself_while_a_document_is_being_extracted(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->create();
        Document::factory()->for($user)->pending()->create();

        $this->actingAs($user)
            ->get(route('documents.index'))
            ->assertSee('En attente')
            ->assertSee('wire:poll', false);
    }

    public function test_the_list_never_loads_the_extracted_text(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->count(2)->create();
        $queries = $this->recordQueries();

        Livewire::actingAs($user)->test(DocumentIndex::class);

        foreach ($queries as $sql) {
            if (str_contains($sql, 'from `documents`')) {
                $this->assertStringNotContainsString('extracted_text', $sql);
                $this->assertStringNotContainsString('select *', $sql);
            }
        }
    }

    /**
     * @return \ArrayObject<int, string>
     */
    private function recordQueries(): \ArrayObject
    {
        /** @var \ArrayObject<int, string> $queries */
        $queries = new \ArrayObject;
        DB::listen(function (QueryExecuted $query) use ($queries): void {
            $queries[] = $query->sql;
        });

        return $queries;
    }
}
