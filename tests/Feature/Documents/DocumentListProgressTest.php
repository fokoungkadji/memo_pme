<?php

namespace Tests\Feature\Documents;

use App\Enums\ExtractionFailure;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Badge de statut de chaque document de la liste, et rafraîchissement automatique :
 * actif seulement tant qu'au moins un document VISIBLE est en cours de traitement.
 */
class DocumentListProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        config(['ai.rag.index_pause.enabled' => true, 'documents.per_page' => 2]);
    }

    private function list(string $query = ''): string
    {
        return $this->actingAs($this->user)->get(route('documents.index').$query)->assertOk()->getContent() ?: '';
    }

    private function text(string $html): string
    {
        return (string) preg_replace('/[ \t\r\n]+/', ' ', html_entity_decode(strip_tags($html)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function document(array $attributes = []): Document
    {
        return Document::factory()->for($this->user)->create($attributes);
    }

    public function test_each_document_shows_its_own_status(): void
    {
        config(['documents.per_page' => 20]);
        $this->document(['title' => 'A', 'extraction_status' => ExtractionStatus::Pending, 'extracted_at' => null]);
        $this->document(['title' => 'B', 'extraction_status' => ExtractionStatus::Processing, 'extracted_at' => null]);
        Document::factory()->for($this->user)->failed(ExtractionFailure::ScannedPdf)->create(['title' => 'C']);
        $this->document(['title' => 'D', 'extracted_at' => now()->subHour()]);
        $this->document(['title' => 'E', 'indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 40, 'indexing_total' => 179]);
        $this->document(['title' => 'F', 'indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Timeout]);
        $this->document(['title' => 'G', 'indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]);

        $text = $this->text($this->list());

        foreach (['En attente', 'Lecture du texte', 'Échec de la lecture', 'En attente de préparation', "Préparation 22\u{00A0}%", 'Échec de la préparation', 'Prêt pour l’assistant'] as $label) {
            $this->assertStringContainsString($label, $text, $label);
        }
    }

    public function test_the_list_uses_the_short_label_for_a_document_being_reindexed(): void
    {
        $this->document([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 10,
            'indexing_total' => 40,
            'indexed_at' => now()->subDay(),
        ]);

        $text = $this->text($this->list());

        $this->assertStringContainsString('Prêt · mise à jour en cours', $text);
        $this->assertStringNotContainsString('Prêt pour l’assistant · mise à jour en cours', $text);
    }

    public function test_a_paused_indexation_is_shown_in_the_list(): void
    {
        $run = (string) Str::uuid();
        Cache::put('rag:index-pause:'.$run, now()->getTimestamp(), 600);
        $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 4, 'indexing_total' => 40, 'indexing_run' => $run]);

        $this->assertStringContainsString('Préparation en pause', $this->text($this->list()));
    }

    public function test_ready_is_never_shown_without_indexed_at(): void
    {
        $this->document(['indexing_status' => IndexingStatus::Completed, 'extracted_at' => now()->subHour()]);

        $this->assertStringNotContainsString('Prêt', $this->text($this->list()));
    }

    public function test_the_list_refreshes_itself_while_a_visible_document_is_being_processed(): void
    {
        $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 4, 'indexing_total' => 40]);

        $this->assertStringContainsString('wire:poll.3s', $this->list());
    }

    public function test_the_list_refreshes_itself_while_a_document_is_being_extracted(): void
    {
        $this->document(['extraction_status' => ExtractionStatus::Pending, 'extracted_at' => null]);

        $this->assertStringContainsString('wire:poll.3s', $this->list());
    }

    public function test_the_list_does_not_refresh_when_nothing_is_running(): void
    {
        $this->document(['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]);
        $this->document(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Unknown]);

        $this->assertStringNotContainsString('wire:poll', $this->list());
    }

    public function test_an_old_document_still_waiting_does_not_keep_the_list_refreshing(): void
    {
        $this->document(['extracted_at' => now()->subMinutes(30)]);

        $html = $this->list();

        $this->assertStringContainsString('En attente de préparation', $this->text($html));
        $this->assertStringNotContainsString('wire:poll', $html);
    }

    public function test_a_recently_extracted_document_waiting_for_indexation_keeps_the_list_refreshing(): void
    {
        $this->document(['extracted_at' => now()->subMinute()]);

        $this->assertStringContainsString('wire:poll.3s', $this->list());
    }

    public function test_only_documents_on_the_visible_page_decide_whether_the_list_refreshes(): void
    {
        // Tri du plus récent au plus ancien, 2 par page : le document en cours est sur la page 2.
        $running = $this->document(['title' => 'En cours', 'indexing_status' => IndexingStatus::Processing, 'indexing_total' => 10]);
        $running->forceFill(['created_at' => now()->subDays(3)])->save();
        $this->document(['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]);
        $this->document(['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]);

        $this->assertStringNotContainsString('wire:poll', $this->list());
        $this->assertStringContainsString('wire:poll.3s', $this->list('?page=2'));
    }

    public function test_the_list_never_exposes_the_run_identifier(): void
    {
        $run = (string) Str::uuid();
        $this->document(['indexing_status' => IndexingStatus::Processing, 'indexing_total' => 10, 'indexing_run' => $run]);

        $this->assertStringNotContainsString($run, $this->list());
    }

    public function test_the_list_does_not_load_the_extracted_text(): void
    {
        $this->document(['extracted_text' => 'TEXTE-SECRET-DU-DOCUMENT', 'indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]);

        $this->assertStringNotContainsString('TEXTE-SECRET-DU-DOCUMENT', $this->list());
    }
}
