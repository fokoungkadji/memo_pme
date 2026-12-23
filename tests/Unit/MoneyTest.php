<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function amounts(): array
    {
        return [
            'zéro' => [0, "0,00\u{00A0}€"],
            'quelques centimes' => [5, "0,05\u{00A0}€"],
            'dizaines de centimes' => [90, "0,90\u{00A0}€"],
            'euros ronds' => [1500, "15,00\u{00A0}€"],
            'avec centimes' => [490, "4,90\u{00A0}€"],
            'milliers' => [123456, "1\u{202F}234,56\u{00A0}€"],
            'millions' => [123456789, "1\u{202F}234\u{202F}567,89\u{00A0}€"],
            'négatif' => [-250, "-2,50\u{00A0}€"],
        ];
    }

    #[DataProvider('amounts')]
    public function test_it_formats_cents_in_french(int $cents, string $expected): void
    {
        $this->assertSame($expected, Money::format($cents));
    }
}
