<?php

namespace Tests\Unit\TextExtraction;

use App\Enums\ExtractionFailure;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\PdfExtractor;
use Tests\TestCase;

class PdfExtractorTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/documents/';

    public function test_it_reads_the_text_of_a_pdf(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'contrat.pdf');

        $this->assertStringContainsString('Contrat de maintenance 2026', $text);
    }

    public function test_a_pdf_that_only_contains_numbers_is_not_taken_for_a_scan(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'chiffres.pdf');

        $this->assertStringContainsString('2024', $text);
    }

    public function test_the_cells_of_a_table_stay_separated(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'tableau.pdf');

        $this->assertStringContainsString("Région | Chiffre\n", $text);
        $this->assertStringContainsString("Île-de-France | 1250\n", $text);
        $this->assertStringContainsString('Bretagne | 830', $text);
        $this->assertStringNotContainsString('RégionChiffre', $text);
        $this->assertStringNotContainsString('Île-de-France1250', $text);
        $this->assertStringContainsString("Ventes par région\nLes ventes ont progressé de 12 % grâce à l’équipe.", $text);
    }

    public function test_a_table_with_cells_on_several_lines_keeps_one_line_per_row(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'tableau-multiligne.pdf');

        $this->assertStringContainsString("\nRéférence | Désignation | Quantité | Prix unitaire HT | Total HT\n", $text);
        $this->assertStringContainsString("\nPO-BAR-160 | Poignée barre inox, entraxe 160 mm, finition brossée | 60 | 6,40 € | 384,00 €\n", $text);
        $this->assertStringContainsString("\nCO-TIR | Coulisse à tiroir à sortie totale 450 mm | 40 | 9,10 € | 364,00 €\n", $text);
    }

    public function test_punctuation_after_a_bold_run_is_not_taken_for_a_cell(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'tableau-multiligne.pdf');

        $this->assertStringContainsString("Le mot de passe contient au moins 14 caractères.\n", $text);
        $this->assertStringContainsString("Le paiement intervient sous 30 jours, par virement.\n", $text);
    }

    public function test_a_sentence_cut_by_a_page_break_stays_in_one_paragraph(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'tableau-multiligne.pdf');

        $this->assertStringContainsString("aux données de\nl'entreprise sans accord écrit.", $text);
    }

    public function test_pages_are_separated_by_a_blank_line_unless_a_sentence_continues(): void
    {
        $this->assertSame("Fin.\n\nSuite", PdfExtractor::joinPages(['Fin.', 'Suite']));
        $this->assertSame("Titre\n\nSuite", PdfExtractor::joinPages(['Titre', 'Suite']));
        $this->assertSame("Total | 12\n\nsuite", PdfExtractor::joinPages(['Total | 12', 'suite']));
        $this->assertSame("accès aux données de\nl'entreprise.", PdfExtractor::joinPages(['accès aux données de', "l'entreprise."]));
        $this->assertSame('Seule page', PdfExtractor::joinPages(['Seule page']));
    }

    public function test_a_justified_paragraph_with_bold_and_italic_runs_is_not_split(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'prose-justifiee.pdf');

        $this->assertStringContainsString('Article 2. Le prix est ferme et définitif ; aucun escompte n’est accordé (sauf accord écrit).', $text);
        $this->assertStringNotContainsString(' | ', $text);
    }

    public function test_a_scanned_pdf_without_text_is_reported_as_such(): void
    {
        $this->assertExtractionFails('scan.pdf', ExtractionFailure::ScannedPdf);
    }

    public function test_a_corrupted_pdf_is_reported_as_corrupted(): void
    {
        $this->assertExtractionFails('corrompu.pdf', ExtractionFailure::Corrupted);
    }

    public function test_a_password_protected_pdf_is_reported_as_protected(): void
    {
        $this->assertExtractionFails('protege.pdf', ExtractionFailure::ProtectedPdf);
    }

    private function assertExtractionFails(string $fixture, ExtractionFailure $expected): void
    {
        try {
            app(PdfExtractor::class)->extract(self::FIXTURES.$fixture);
            $this->fail('L’extraction aurait dû échouer.');
        } catch (ExtractionException $exception) {
            $this->assertSame($expected, $exception->failure);
        }
    }
}
