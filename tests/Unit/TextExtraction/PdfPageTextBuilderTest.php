<?php

namespace Tests\Unit\TextExtraction;

use App\Services\TextExtraction\PdfPageTextBuilder;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Smalot\PdfParser\Page;

class PdfPageTextBuilderTest extends TestCase
{
    public function test_fragments_far_apart_on_one_line_become_cells(): void
    {
        $page = $this->page('Région Chiffre', [
            [[1, 0, 0, 1, 50.0, 700.0], 'Région'],
            [[1, 0, 0, 1, 180.0, 700.0], 'Chiffre'],
            [[1, 0, 0, 1, 50.0, 680.0], 'Bretagne'],
            [[1, 0, 0, 1, 180.0, 680.0], '830'],
        ]);

        $this->assertSame("Région | Chiffre\nBretagne | 830", (new PdfPageTextBuilder)->build($page));
    }

    public function test_a_cell_ending_or_starting_with_punctuation_is_not_glued_to_its_neighbour(): void
    {
        $page = $this->page('Nord/ Sud 12 % 3', [
            [[1, 0, 0, 1, 50.0, 700.0], 'Nord/'],
            [[1, 0, 0, 1, 150.0, 700.0], 'Sud'],
            [[1, 0, 0, 1, 50.0, 680.0], '12'],
            [[1, 0, 0, 1, 150.0, 680.0], '% 3'],
        ]);

        $this->assertSame("Nord/ | Sud\n12 | % 3", (new PdfPageTextBuilder)->build($page));
    }

    public function test_runs_of_one_sentence_are_not_separated(): void
    {
        $page = $this->page('Un mot en gras, fini', [
            [[1, 0, 0, 1, 50.0, 700.0], 'Un mot en '],
            [[1, 0, 0, 1, 100.0, 700.0], 'gras'],
            [[1, 0, 0, 1, 122.0, 700.0], ', fini'],
        ]);

        $this->assertSame('Un mot en gras, fini', (new PdfPageTextBuilder)->build($page));
    }

    public function test_a_fragment_going_back_to_the_left_starts_a_new_line(): void
    {
        $page = $this->page('Colonne un Colonne deux', [
            [[1, 0, 0, 1, 300.0, 700.0], 'Colonne deux'],
            [[1, 0, 0, 1, 50.0, 700.0], 'Colonne un'],
        ]);

        $this->assertSame("Colonne deux\nColonne un", (new PdfPageTextBuilder)->build($page));
    }

    public function test_it_falls_back_to_the_plain_text_when_positions_cannot_be_read(): void
    {
        $page = $this->createStub(Page::class);
        $page->method('getText')->willReturn('Texte simple de la page');
        $page->method('getDataTm')->willThrowException(new RuntimeException('illisible'));

        $this->assertSame('Texte simple de la page', (new PdfPageTextBuilder)->build($page));
    }

    public function test_it_falls_back_to_the_plain_text_when_positions_lose_text(): void
    {
        $page = $this->page('Un long texte complet avec beaucoup de mots', [
            [[1, 0, 0, 1, 50.0, 700.0], 'Un long'],
        ]);

        $this->assertSame('Un long texte complet avec beaucoup de mots', (new PdfPageTextBuilder)->build($page));
    }

    /**
     * @param  list<array{0: list<float|int>, 1: string}>  $dataTm
     */
    private function page(string $plainText, array $dataTm): Page
    {
        $page = $this->createStub(Page::class);
        $page->method('getText')->willReturn($plainText);
        $page->method('getDataTm')->willReturn($dataTm);

        return $page;
    }
}
