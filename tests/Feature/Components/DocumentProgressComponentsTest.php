<?php

namespace Tests\Feature\Components;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Support\DocumentProgress;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentProgressComponentsTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function progress(array $attributes = [], bool $paused = false): DocumentProgress
    {
        return DocumentProgress::for(Document::unguarded(fn (): Document => new Document([
            'extraction_status' => ExtractionStatus::Completed,
            'indexing_status' => IndexingStatus::Pending,
            'indexing_processed' => 0,
            'extracted_at' => now(),
            ...$attributes,
        ])), paused: $paused);
    }

    private function badgeText(DocumentProgress $progress, bool $compact = false): string
    {
        $html = (string) $this->blade('<x-document-status-badge :progress="$progress" :compact="$compact" />', [
            'progress' => $progress,
            'compact' => $compact,
        ]);

        return trim((string) preg_replace('/[ \t\r\n]+/', ' ', html_entity_decode(strip_tags($html))));
    }

    /**
     * @return array<string, array{array<string, mixed>, bool, bool, string}>
     */
    public static function badges(): array
    {
        $indexing = ['indexing_status' => IndexingStatus::Processing, 'indexing_processed' => 40, 'indexing_total' => 179];
        $reindexing = [...$indexing, 'indexed_at' => now()->subDay()];

        // [attributs du document, en pause, version courte, libellé attendu]
        return [
            'attente de lecture' => [['extraction_status' => ExtractionStatus::Pending], false, false, 'En attente'],
            'lecture' => [['extraction_status' => ExtractionStatus::Processing], false, false, 'Lecture du texte'],
            'lecture échouée' => [['extraction_status' => ExtractionStatus::Failed], false, false, 'Échec de la lecture'],
            'attente d’indexation' => [[], false, false, 'En attente de préparation'],
            'indexation avec pourcentage' => [$indexing, false, false, "Préparation 22\u{00A0}%"],
            'indexation sans total' => [['indexing_status' => IndexingStatus::Processing], false, false, 'Préparation en cours'],
            'pause' => [$indexing, true, false, 'Préparation en pause'],
            'échec' => [['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Timeout], false, false, 'Échec de la préparation'],
            'prêt' => [['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()], false, false, 'Prêt pour l’assistant'],
            'réindexation' => [$reindexing, false, false, 'Prêt pour l’assistant · mise à jour en cours'],
            'réindexation, version courte' => [$reindexing, false, true, 'Prêt · mise à jour en cours'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    #[DataProvider('badges')]
    public function test_the_badge_names_each_state(array $attributes, bool $paused, bool $compact, string $label): void
    {
        $this->assertStringContainsString($label, $this->badgeText($this->progress($attributes, $paused), $compact));
    }

    public function test_ready_is_never_shown_without_indexed_at(): void
    {
        $text = $this->badgeText($this->progress(['indexing_status' => IndexingStatus::Completed]));

        $this->assertStringNotContainsString('Prêt', $text);
    }

    public function test_a_document_not_indexed_yet_is_not_called_ready_for_the_assistant(): void
    {
        $text = $this->badgeText($this->progress([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 4,
            'indexing_total' => 40,
        ]));

        $this->assertStringNotContainsString('Prêt', $text);
    }

    public function test_the_progress_bar_exposes_its_values_to_assistive_technology(): void
    {
        $this->blade('<x-progress-bar :value="40" :max="179" label="Préparation du document" text="40 passages sur 179" />')
            ->assertSee('role="progressbar"', false)
            ->assertSee('aria-valuemin="0"', false)
            ->assertSee('aria-valuenow="40"', false)
            ->assertSee('aria-valuemax="179"', false)
            ->assertSee('aria-valuetext="40 passages sur 179"', false)
            ->assertSee('aria-label="Préparation du document"', false);
    }

    public function test_the_progress_bar_needs_no_inline_style(): void
    {
        $html = (string) $this->blade('<x-progress-bar :value="40" :max="179" label="Indexation" text="40 sur 179" />');

        $this->assertStringNotContainsString('style=', $html);
    }

    public function test_the_stages_list_the_three_steps_in_order_and_marks_the_current_one(): void
    {
        $html = (string) $this->blade('<x-document-stages :progress="$progress" />', [
            'progress' => $this->progress(['indexing_status' => IndexingStatus::Processing, 'indexing_total' => 10]),
        ]);
        $text = html_entity_decode($html);

        $this->assertMatchesRegularExpression('/Lecture du texte.*Préparation de la recherche.*Prêt pour l’assistant/su', $text);
        $this->assertSame(1, substr_count($html, 'aria-current="step"'));
        $this->assertStringContainsString('Terminée', $html);
        $this->assertStringContainsString('En cours', $html);
        $this->assertStringContainsString('À venir', $html);
    }

    public function test_a_failed_step_is_announced_without_relying_on_colour(): void
    {
        $html = (string) $this->blade('<x-document-stages :progress="$progress" />', [
            'progress' => $this->progress(['indexing_status' => IndexingStatus::Failed, 'indexing_failure' => IndexingFailure::Unknown]),
        ]);

        $this->assertStringContainsString('Échec', $html);
        $this->assertStringNotContainsString('aria-current="step"', $html);
    }

    public function test_all_steps_are_done_when_the_document_is_ready(): void
    {
        $html = (string) $this->blade('<x-document-stages :progress="$progress" />', [
            'progress' => $this->progress(['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]),
        ]);

        $this->assertSame(3, substr_count($html, 'Terminée'));
        $this->assertStringNotContainsString('À venir', $html);
    }
}
