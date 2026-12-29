<?php

namespace Tests\Unit;

use App\Support\CsvCell;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cellules de l'export CSV (tâche 22.4) : injection de formules neutralisée, puis mise entre guillemets
 * des cellules qui contiennent le séparateur (« ; »), un guillemet ou un saut de ligne.
 */
class CsvCellTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function formulaPrefixes(): array
    {
        return [
            'égal' => ['=1+1'],
            'plus' => ['+33612345678'],
            'moins' => ['-2+3'],
            'arobase' => ['@SUM(A1:A2)'],
            'tabulation' => ["\t=1+1"],
            'retour chariot' => ["\r=1+1"],
        ];
    }

    #[DataProvider('formulaPrefixes')]
    public function test_a_text_that_looks_like_a_formula_gets_an_apostrophe(string $text): void
    {
        $cell = CsvCell::text($text);

        $this->assertStringStartsWith("'", ltrim($cell, '"'));
        $this->assertStringNotContainsString(';'.$text[0], $cell);
    }

    public function test_the_apostrophe_goes_before_the_dangerous_character_and_nothing_else_changes(): void
    {
        $this->assertSame("'=1+1", CsvCell::text('=1+1'));
        $this->assertSame("'+alice@example.com", CsvCell::text('+alice@example.com'));
        $this->assertSame("'-1", CsvCell::text('-1'));
        $this->assertSame("'@x", CsvCell::text('@x'));
    }

    public function test_a_formula_starting_with_a_control_character_is_neutralized_then_quoted_when_needed(): void
    {
        $this->assertSame("'\t=1+1", CsvCell::text("\t=1+1"));
        $this->assertSame("\"'\r=1+1\"", CsvCell::text("\r=1+1"));
    }

    public function test_a_plain_text_is_left_alone(): void
    {
        $this->assertSame('llama3.2', CsvCell::text('llama3.2'));
        $this->assertSame('alice@example.com', CsvCell::text('alice@example.com'));
        $this->assertSame('Répondue', CsvCell::text('Répondue'));
        $this->assertSame('', CsvCell::text(''));
    }

    public function test_a_dangerous_character_in_the_middle_is_not_a_formula(): void
    {
        $this->assertSame('a=b', CsvCell::text('a=b'));
        $this->assertSame('1-2', CsvCell::text('1-2'));
    }

    public function test_a_text_with_a_semicolon_is_quoted(): void
    {
        $this->assertSame('"a;b"', CsvCell::text('a;b'));
    }

    public function test_a_text_with_a_quote_is_quoted_and_the_quote_doubled(): void
    {
        $this->assertSame('"dit ""oui"""', CsvCell::text('dit "oui"'));
    }

    public function test_a_text_with_a_line_break_is_quoted(): void
    {
        $this->assertSame("\"a\nb\"", CsvCell::text("a\nb"));
        $this->assertSame("\"a\r\nb\"", CsvCell::text("a\r\nb"));
    }

    public function test_a_model_name_with_a_semicolon_and_a_quote_stays_one_cell(): void
    {
        $line = CsvCell::line(['1', CsvCell::text('mo;del"x'), '2']);

        $this->assertSame('1;"mo;del""x";2', $line);
        $this->assertSame(['1', 'mo;del"x', '2'], str_getcsv($line, ';', '"', ''));
    }

    public function test_a_neutralized_and_quoted_cell_is_read_back_with_its_apostrophe(): void
    {
        $line = CsvCell::line([CsvCell::text('=cmd|"x";y')]);

        $this->assertSame(["'=cmd|\"x\";y"], str_getcsv($line, ';', '"', ''));
    }

    public function test_a_line_joins_the_cells_with_semicolons_and_ends_with_crlf(): void
    {
        $this->assertSame('a;;c', CsvCell::line(['a', '', 'c']));
        $this->assertSame("a;b\r\n", CsvCell::line(['a', 'b']).CsvCell::LINE_END);
    }
}
