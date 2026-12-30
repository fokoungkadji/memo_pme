<?php

namespace Tests\Feature\Documents;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Livewire\Documents\ShowDocument;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use App\Services\Rag\IndexingTimer;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Carte « Préparation pour l'assistant » de la page d'un document : étapes, progression,
 * pause, échec, document prêt, réindexation d'un document déjà indexé.
 */
class DocumentIndexingPageTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        config(['ai.rag.index_pause.enabled' => true, 'ai.rag.index_chunks_per_job' => 4]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function page(array $attributes = []): string
    {
        $document = Document::factory()->for($this->user)->create($attributes);

        return $this->actingAs($this->user)->get(route('documents.show', $document))->assertOk()->getContent() ?: '';
    }

    private function text(string $html): string
    {
        return html_entity_decode(strip_tags($html));
    }

    /**
     * Texte de la région annoncée aux lecteurs d'écran pour l'indexation.
     */
    private function announcement(string $html): string
    {
        $this->assertSame(1, preg_match('/<p[^>]*id="indexing-announcement"[^>]*>(.*?)<\/p>/s', $html, $found), 'Région annoncée introuvable.');
        $this->assertStringContainsString('aria-live="polite"', $found[0]);

        return trim(html_entity_decode(strip_tags($found[1])));
    }

    /**
     * Libellé du badge de statut (sans le préfixe lu seulement par les lecteurs d'écran).
     */
    private function badgeLabel(string $html): string
    {
        $this->assertSame(1, preg_match('/<span class="sr-only">Statut[^<]*<\/span>\s*(.*?)\s*<\/span>/su', $html, $found), 'Badge de statut introuvable.');

        return trim(html_entity_decode($found[1]));
    }

    /**
     * Libellé d'état de chaque étape (Extraction, Indexation, Prêt), dans l'ordre.
     *
     * @return list<string>
     */
    private function stepStates(string $html): array
    {
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $states = [];

        foreach ((new DOMXPath($document))->query('//ol[@aria-label]/li/div/p[2]') ?: [] as $node) {
            $states[] = trim($node->textContent);
        }

        return $states;
    }

    public function test_a_document_waiting_for_its_text_says_it_will_be_read_not_that_it_is_being_read(): void
    {
        $html = $this->page(['extraction_status' => ExtractionStatus::Pending, 'extracted_at' => null]);

        $this->assertSame(['En attente', 'À venir', 'À venir'], $this->stepStates($html));
        $this->assertStringContainsString('Le texte du document va être lu.', $this->text($html));
        $this->assertStringNotContainsString('en cours de lecture', $this->text($html));
    }

    public function test_a_document_being_read_shows_the_extraction_step_in_progress(): void
    {
        $html = $this->page(['extraction_status' => ExtractionStatus::Processing, 'extracted_at' => null]);

        $this->assertSame(['En cours', 'À venir', 'À venir'], $this->stepStates($html));
        $this->assertStringContainsString('en cours de lecture', $this->text($html));
    }

    public function test_a_document_waiting_for_indexation_shows_the_indexing_step_as_waiting(): void
    {
        $html = $this->page(['extracted_at' => now()->subMinute()]);

        $this->assertSame(['Terminée', 'En attente', 'À venir'], $this->stepStates($html));
    }

    public function test_a_failed_reindexation_marks_the_ready_step_as_done(): void
    {
        $html = $this->page(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Timeout, 'indexed_at' => now()->subDay()]);

        $this->assertSame(['Terminée', 'Échec', 'Terminée'], $this->stepStates($html));
    }

    public function test_a_first_failed_indexation_says_the_ready_step_did_not_happen(): void
    {
        $html = $this->page(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Timeout]);

        $this->assertSame(['Terminée', 'Échec', 'Non effectuée'], $this->stepStates($html));
    }

    public function test_an_old_document_still_waiting_says_the_page_no_longer_refreshes(): void
    {
        $this->assertStringContainsString(
            "Cette page ne se met plus à jour toute seule\u{00A0}: rechargez-la pour voir l’avancement.",
            $this->text($this->page(['extracted_at' => now()->subMinutes(30)])),
        );
        $this->assertStringNotContainsString('ne se met plus à jour', $this->text($this->page(['extracted_at' => now()->subMinute()])));
    }

    public function test_a_document_waiting_for_its_text_shows_the_three_steps(): void
    {
        $html = $this->page(['extraction_status' => ExtractionStatus::Pending, 'extracted_at' => null]);
        $text = $this->text($html);

        $this->assertStringContainsString('Préparation pour l’assistant', $text);
        $this->assertMatchesRegularExpression('/Lecture du texte.*Préparation de la recherche.*Prêt pour l’assistant/su', $text);
        $this->assertStringContainsString('Pas encore utilisable par l’assistant', $text);
        $this->assertStringContainsString('wire:poll', $html);
    }

    public function test_an_indexation_in_progress_shows_the_count_and_an_accessible_bar(): void
    {
        $html = $this->page([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 40,
            'indexing_total' => 179,
        ]);

        $this->assertStringContainsString("Préparation de la recherche\u{00A0}: 40 / 179 passages", $this->text($html));
        $this->assertStringContainsString('role="progressbar"', $html);
        $this->assertStringContainsString('aria-valuenow="40"', $html);
        $this->assertStringContainsString('aria-valuemax="179"', $html);
        $this->assertStringContainsString('Pas encore utilisable par l’assistant', $this->text($html));
        $this->assertStringContainsString('wire:poll.3s', $html);
    }

    public function test_an_indexation_without_total_yet_shows_no_bar(): void
    {
        $html = $this->page(['indexing_status' => IndexingStatus::Processing]);

        $this->assertStringNotContainsString('role="progressbar"', $html);
        $this->assertStringContainsString('Préparation de la recherche en cours…', $this->text($html));
    }

    public function test_the_estimate_is_shown_only_when_it_is_reliable(): void
    {
        $run = (string) Str::uuid();
        $attributes = ['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 40, 'indexing_total' => 160, 'indexing_run' => $run];

        $this->assertStringNotContainsString('Temps restant estimé', $this->text($this->page($attributes)));

        app(IndexingTimer::class)->markStarted($run);
        $this->travel(40)->seconds();

        $this->assertStringContainsString("Temps restant estimé\u{00A0}: environ 2 minutes", $this->text($this->page($attributes)));
    }

    public function test_a_paused_indexation_says_so_and_shows_no_estimate(): void
    {
        $run = (string) Str::uuid();
        Cache::put('rag:index-pause:'.$run, now()->getTimestamp(), 600);
        app(IndexingTimer::class)->markStarted($run);
        $this->travel(40)->seconds();

        $html = $this->page(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 40, 'indexing_total' => 160, 'indexing_run' => $run]);

        $this->assertStringContainsString('Préparation de la recherche en pause pendant qu’une question est traitée', $this->text($html));
        $this->assertStringNotContainsString('Temps restant estimé', $this->text($html));
        $this->assertStringContainsString('aria-valuenow="40"', $html);
        $this->assertStringContainsString('wire:poll.3s', $html);
        $this->assertSame('Préparation en pause', $this->badgeLabel($html));
    }

    public function test_a_failed_indexation_shows_a_clear_message_and_the_retry_button(): void
    {
        $html = $this->page(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::AiUnavailable]);
        $text = $this->text($html);

        $this->assertStringContainsString(IndexingFailure::AiUnavailable->message(), $text);
        $this->assertStringContainsString('Réessayer la préparation', $text);
        $this->assertStringContainsString('Pas encore utilisable par l’assistant', $text);
        $this->assertStringNotContainsString('wire:poll', $html);
        $this->assertDoesNotMatchRegularExpression('/exception|ollama|embed|stack|sql/i', $text);
    }

    public function test_a_ready_document_shows_the_chunk_count_and_the_indexation_date_in_paris_time(): void
    {
        $document = Document::factory()->for($this->user)->create([
            'indexing_status' => IndexingStatus::Completed,
            'indexed_at' => '2026-12-24 12:05:00',
            'indexing_total' => 3,
            'indexing_processed' => 3,
        ]);
        DocumentChunk::factory()->count(3)->for($document)->create();

        $html = $this->actingAs($this->user)->get(route('documents.show', $document))->assertOk()->getContent() ?: '';
        $text = $this->text($html);

        $this->assertStringContainsString('Ce document peut être interrogé par l’assistant', $text);
        $this->assertStringContainsString('3 passages', $text);
        $this->assertStringContainsString('Préparé le 24/12/2026 à 13:05', $text);
        $this->assertSame('Prêt pour l’assistant', $this->badgeLabel($html));
        $this->assertStringNotContainsString('wire:poll', $html);
        $this->assertStringNotContainsString('role="progressbar"', $html);
    }

    public function test_ready_is_not_claimed_without_indexed_at(): void
    {
        $html = $this->page(['indexing_status' => IndexingStatus::Completed, 'extracted_at' => now()->subHour()]);
        $text = $this->text($html);

        $this->assertNotSame('Prêt pour l’assistant', $this->badgeLabel($html));
        $this->assertStringNotContainsString('Ce document peut être interrogé par l’assistant', $text);
        $this->assertStringContainsString('Pas encore utilisable par l’assistant', $text);
    }

    public function test_a_document_being_reindexed_stays_usable_with_its_previous_version(): void
    {
        $html = $this->page([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 10,
            'indexing_total' => 40,
            'indexed_at' => now()->subDay(),
        ]);
        $text = $this->text($html);

        $this->assertSame('Prêt pour l’assistant · mise à jour en cours', $this->badgeLabel($html));
        $this->assertStringContainsString('reste utilisable avec sa version précédente', $text);
        $this->assertStringNotContainsString('Pas encore utilisable', $text);
    }

    public function test_a_failed_reindexation_keeps_the_previous_version_usable(): void
    {
        $text = $this->text($this->page([
            'indexing_status' => IndexingStatus::Failed,
            'indexing_failure' => IndexingFailure::Timeout,
            'indexed_at' => now()->subDay(),
        ]));

        $this->assertStringContainsString(IndexingFailure::Timeout->message(), $text);
        $this->assertStringContainsString('reste utilisable avec sa version précédente', $text);
    }

    public function test_the_announcement_names_the_stage_and_never_the_chunk_counter(): void
    {
        $announcement = $this->announcement($this->page([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 40,
            'indexing_total' => 179,
        ]));

        $this->assertSame('Préparation de la recherche en cours.', $announcement);
        $this->assertStringNotContainsString('40', $announcement);
        $this->assertStringNotContainsString('179', $announcement);
    }

    public function test_the_announcement_changes_with_the_stage_and_announces_the_end(): void
    {
        $ready = $this->announcement($this->page(['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]));
        $failed = $this->announcement($this->page(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Unknown]));

        $this->assertSame('Le document est prêt pour l’assistant.', $ready);
        $this->assertSame('La préparation de la recherche a échoué.', $failed);
    }

    public function test_the_progress_bar_is_not_inside_a_live_region(): void
    {
        $html = $this->page(['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 4, 'indexing_total' => 10]);

        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new DOMXPath($document);

        $this->assertSame(1, $xpath->query('//progress')->length);
        $this->assertSame(0, $xpath->query('//progress/ancestor::*[@aria-live]')->length);
    }

    public function test_an_old_document_still_waiting_is_not_polled(): void
    {
        $html = $this->page(['extracted_at' => now()->subMinutes(30)]);

        $this->assertSame('En attente de préparation', $this->badgeLabel($html));
        $this->assertStringNotContainsString('wire:poll', $html);
    }

    public function test_a_recently_extracted_document_waiting_for_indexation_is_polled(): void
    {
        $this->assertStringContainsString('wire:poll.3s', $this->page(['extracted_at' => now()->subMinute()]));
    }

    public function test_the_page_never_exposes_the_run_identifier(): void
    {
        $run = (string) Str::uuid();

        $html = $this->page(['indexing_status' => IndexingStatus::Processing, 'indexing_total' => 10, 'indexing_run' => $run]);

        $this->assertStringNotContainsString($run, $html);
    }

    public function test_the_retry_button_is_for_the_owner_only(): void
    {
        $document = Document::factory()->for($this->user)->create([
            'indexing_status' => IndexingStatus::Failed,
            'indexing_failure' => IndexingFailure::AiUnavailable,
        ]);

        Livewire::actingAs(User::factory()->create())->test(ShowDocument::class, ['document' => $document->id])->assertNotFound();
        Livewire::actingAs(User::factory()->admin()->create())->test(ShowDocument::class, ['document' => $document->id])->assertNotFound();
        Livewire::actingAs($this->user)->test(ShowDocument::class, ['document' => $document->id])->assertSee('Réessayer la préparation');
    }
}
