<?php

namespace Tests\Unit;

use App\Support\NumberFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NumberFormatTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function integers(): array
    {
        return [
            'zéro' => [0, '0'],
            'moins de mille' => [999, '999'],
            'mille' => [1000, "1\u{202F}000"],
            'milliers' => [1960, "1\u{202F}960"],
            'millions' => [1234567, "1\u{202F}234\u{202F}567"],
            'négatif' => [-2000, "-2\u{202F}000"],
        ];
    }

    #[DataProvider('integers')]
    public function test_it_groups_thousands_with_a_narrow_no_break_space(int $value, string $expected): void
    {
        $this->assertSame($expected, NumberFormat::integer($value));
    }
}
