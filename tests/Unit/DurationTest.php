<?php

namespace Tests\Unit;

use App\Support\Duration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DurationTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function delays(): array
    {
        return [
            'zéro devient une seconde' => [0, '1 seconde'],
            'une seconde' => [1, '1 seconde'],
            'secondes' => [52, '52 secondes'],
            'une minute' => [60, '1 minute'],
            'minutes pleines' => [540, '9 minutes'],
            'minutes et secondes' => [560, '9 minutes et 20 secondes'],
            'une minute une seconde' => [61, '1 minute et 1 seconde'],
        ];
    }

    #[DataProvider('delays')]
    public function test_it_formats_delays_in_french(int $seconds, string $expected): void
    {
        $this->assertSame($expected, Duration::format($seconds));
    }
}
