<?php

namespace Tests\Unit\TextExtraction;

use App\Services\TextExtraction\TextCleaner;
use PHPUnit\Framework\TestCase;

class TextCleanerTest extends TestCase
{
    public function test_it_keeps_paragraphs_and_removes_extra_blank_lines(): void
    {
        $text = "Premier paragraphe.\r\n\r\n\r\n\r\nDeuxième paragraphe.\rSuite.";

        $this->assertSame("Premier paragraphe.\n\nDeuxième paragraphe.\nSuite.", (new TextCleaner)->clean($text));
    }

    public function test_it_collapses_spaces_and_trims_each_line(): void
    {
        $text = "   Titre   du\t\tdocument   \n   ligne  suivante ";

        $this->assertSame("Titre du document\nligne suivante", (new TextCleaner)->clean($text));
    }

    public function test_it_removes_invisible_characters(): void
    {
        $text = "\u{FEFF}Fac\u{200B}ture\u{00AD} n°\u{00A0}12\u{0007}\u{200D} payée\u{2060}.";

        $this->assertSame('Facture n° 12 payée.', (new TextCleaner)->clean($text));
    }

    public function test_it_replaces_invalid_utf8_bytes_instead_of_failing(): void
    {
        $cleaned = (new TextCleaner)->clean("Prix \xFF\xFE : 10 euros");

        $this->assertTrue(mb_check_encoding($cleaned, 'UTF-8'));
        $this->assertStringContainsString('10 euros', $cleaned);
    }

    public function test_it_counts_words_with_apostrophes_and_numbers(): void
    {
        $cleaner = new TextCleaner;

        $this->assertSame(7, $cleaner->countWords('L’accueil des salariés : étape 1, le badge-visiteur.'));
        $this->assertSame(0, $cleaner->countWords(" \n … "));
    }
}
