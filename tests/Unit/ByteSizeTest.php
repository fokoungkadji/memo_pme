<?php

namespace Tests\Unit;

use App\Support\ByteSize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ByteSizeTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function sizes(): array
    {
        return [
            'zéro' => [0, "0\u{00A0}octet"],
            'un octet' => [1, "1\u{00A0}octet"],
            'octets' => [512, "512\u{00A0}octets"],
            'kilo-octets' => [1_536, "1,5\u{00A0}Ko"],
            'méga-octets' => [10 * 1024 * 1024, "10\u{00A0}Mo"],
            'giga-octets' => [(int) (2.25 * 1024 ** 3), "2,3\u{00A0}Go"],
        ];
    }

    #[DataProvider('sizes')]
    public function test_it_formats_a_size_in_french(int $bytes, string $expected): void
    {
        $this->assertSame($expected, ByteSize::format($bytes));
    }
}
