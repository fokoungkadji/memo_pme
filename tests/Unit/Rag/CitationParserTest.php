<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\Answering\CitationParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CitationParserTest extends TestCase
{
    /**
     * @return array<string, array{string, list<int>}>
     */
    public static function validFormats(): array
    {
        return [
            'un numéro' => ['Le plafond est de 25 € [1].', [1]],
            'deux crochets collés' => ['Voir la note [1][2].', [1, 2]],
            'deux crochets séparés' => ['Voir [1] puis [3].', [1, 3]],
            'liste avec virgule et espace' => ['Voir [1, 2].', [1, 2]],
            'liste avec virgule sans espace' => ['Voir [2,3].', [2, 3]],
            'liste avec point-virgule' => ['Voir [1; 3].', [1, 3]],
            'plage avec trait d’union' => ['Voir [1-3].', [1, 2, 3]],
            'plage avec tiret demi-cadratin' => ['Voir [1–3].', [1, 2, 3]],
            'plage avec espaces' => ['Voir [2 - 4].', [2, 3, 4]],
            'liste et plage' => ['Voir [1, 3-4].', [1, 3, 4]],
            'espaces dans les crochets' => ['Voir [ 2 ].', [2]],
            'ordre d’apparition, sans doublon' => ['A [3]. B [1]. C [3][1][2].', [3, 1, 2]],
            'aucune citation' => ['Une réponse sans numéro.', []],
            'des crochets qui ne sont pas des citations' => ['Voir [annexe] et [a1] et [].', []],
        ];
    }

    /**
     * @param  list<int>  $expected
     */
    #[DataProvider('validFormats')]
    public function test_it_reads_every_citation_format(string $text, array $expected): void
    {
        $citations = (new CitationParser)->parse($text, 5);

        $this->assertSame($expected, $citations->numbers);
        $this->assertSame(0, $citations->invalidCount);
    }

    public function test_a_citation_that_matches_no_excerpt_is_ignored_and_counted(): void
    {
        $citations = (new CitationParser)->parse('Vrai [1], inventé [7], inventé aussi [0], et [2, 9].', 3);

        $this->assertSame([1, 2], $citations->numbers);
        $this->assertSame(3, $citations->invalidCount);
    }

    public function test_a_range_is_cut_to_the_excerpts_that_exist_and_counted_once(): void
    {
        $citations = (new CitationParser)->parse('Voir [2-99999].', 3);

        $this->assertSame([2, 3], $citations->numbers);
        $this->assertSame(1, $citations->invalidCount);
    }

    public function test_a_reversed_range_is_invalid(): void
    {
        $citations = (new CitationParser)->parse('Voir [3-1].', 5);

        $this->assertSame([], $citations->numbers);
        $this->assertSame(1, $citations->invalidCount);
    }

    public function test_a_huge_number_is_invalid_and_does_not_overflow(): void
    {
        $citations = (new CitationParser)->parse('Voir [99999999999999999999999] et [1].', 5);

        $this->assertSame([1], $citations->numbers);
        $this->assertSame(1, $citations->invalidCount);
    }

    public function test_every_number_is_invalid_when_no_excerpt_was_sent(): void
    {
        $citations = (new CitationParser)->parse('Voir [1].', 0);

        $this->assertSame([], $citations->numbers);
        $this->assertSame(1, $citations->invalidCount);
    }

    public function test_citations_in_a_fenced_code_block_are_ignored(): void
    {
        $text = "Avant [1].\n```\nlist[2] = [3]\n```\nAprès [4].";

        $citations = (new CitationParser)->parse($text, 5);

        $this->assertSame([1, 4], $citations->numbers);
        $this->assertSame(0, $citations->invalidCount);
    }

    public function test_a_code_block_that_is_never_closed_hides_the_rest_of_the_answer(): void
    {
        $citations = (new CitationParser)->parse("Avant [1].\n```php\n\$a[2] = 1;\nSuite [3].", 5);

        $this->assertSame([1], $citations->numbers);
    }

    public function test_citations_in_tilde_fences_and_inline_code_are_ignored(): void
    {
        $text = "Avant [1]. `tableau[2]` puis ~~~\n[3]\n~~~ et [4].";

        $citations = (new CitationParser)->parse($text, 5);

        $this->assertSame([1, 4], $citations->numbers);
    }

    public function test_an_invalid_citation_in_a_code_block_is_not_counted(): void
    {
        $citations = (new CitationParser)->parse("```\nx[42]\n```\n[1]", 2);

        $this->assertSame([1], $citations->numbers);
        $this->assertSame(0, $citations->invalidCount);
    }

    public function test_a_very_long_answer_is_read_quickly(): void
    {
        $text = str_repeat('Une phrase de la réponse [1][2], suite [3-4]. ', 20_000);

        $start = microtime(true);
        $citations = (new CitationParser)->parse($text, 4);

        $this->assertSame([1, 2, 3, 4], $citations->numbers);
        $this->assertLessThan(1.0, microtime(true) - $start);
    }
}
