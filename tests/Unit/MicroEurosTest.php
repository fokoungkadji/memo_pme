<?php

namespace Tests\Unit;

use App\Support\MicroEuros;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MicroEurosTest extends TestCase
{
    /**
     * @return array<string, array{string, int}>
     */
    public static function readablePrices(): array
    {
        return [
            'virgule' => ['0,43', 430_000],
            'point' => ['0.43', 430_000],
            'entier' => ['2', 2_000_000],
            'six décimales' => ['0,000001', 1],
            'espaces autour' => ['  1,54 ', 1_540_000],
            'milliers à la française' => ["1\u{202F}000,5", 1_000_500_000],
            'zéro' => ['0', 0],
            'une seule décimale' => ['0,5', 500_000],
        ];
    }

    #[DataProvider('readablePrices')]
    public function test_a_price_in_euros_is_read_as_exact_micro_euros(string $text, int $micros): void
    {
        $this->assertSame($micros, MicroEuros::parse($text));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadablePrices(): array
    {
        return [
            'vide' => [''],
            'texte' => ['abc'],
            'négatif' => ['-1'],
            'sept décimales' => ['0,0000001'],
            'deux séparateurs' => ['1,2,3'],
            'notation scientifique' => ['1e3'],
            'symbole' => ['0,43 €'],
            'séparateur seul' => [','],
            'trop long' => ['12345678'],
        ];
    }

    #[DataProvider('unreadablePrices')]
    public function test_an_unreadable_price_gives_null(string $text): void
    {
        $this->assertNull(MicroEuros::parse($text));
    }

    public function test_the_conversion_never_goes_through_a_float(): void
    {
        // 0,29 × 100 vaut 28,999… en flottant : la lecture doit rester exacte.
        $this->assertSame(290_000, MicroEuros::parse('0,29'));
        $this->assertSame(4_350_000, MicroEuros::parse('4,35'));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function formattedAmounts(): array
    {
        return [
            'prix courant' => [430_000, "0,43\u{00A0}€"],
            'deux décimales au moins' => [1_000_000, "1,00\u{00A0}€"],
            'décimales utiles gardées' => [1_540_000, "1,54\u{00A0}€"],
            'micro-euros' => [564, "0,000564\u{00A0}€"],
            'un micro-euro' => [1, "0,000001\u{00A0}€"],
            'milliers' => [1_234_567_000, "1\u{202F}234,567\u{00A0}€"],
            'zéro' => [0, "0,00\u{00A0}€"],
        ];
    }

    #[DataProvider('formattedAmounts')]
    public function test_micro_euros_are_shown_in_euros_with_french_separators(int $micros, string $expected): void
    {
        $this->assertSame($expected, MicroEuros::format($micros));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function plainAmounts(): array
    {
        return [
            'zéro' => [0, '0,000000'],
            'un micro-euro' => [1, '0,000001'],
            'prix courant' => [430_000, '0,430000'],
            'milliers sans séparateur' => [1_234_567_890, '1234,567890'],
            'un euro' => [1_000_000, '1,000000'],
        ];
    }

    #[DataProvider('plainAmounts')]
    public function test_plain_amounts_for_a_spreadsheet_have_six_decimals_and_no_thousands_separator(int $micros, string $expected): void
    {
        $this->assertSame($expected, MicroEuros::plain($micros));
        $this->assertSame($micros, MicroEuros::parse($expected));
    }

    public function test_what_is_shown_can_be_read_back(): void
    {
        foreach ([1, 564, 430_000, 1_540_000, 999_999_999] as $micros) {
            $shown = trim(str_replace("\u{00A0}€", '', MicroEuros::format($micros)));

            $this->assertSame($micros, MicroEuros::parse($shown));
        }
    }
}
