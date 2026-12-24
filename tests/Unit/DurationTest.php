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

    /**
     * @return array<string, array{int, string}>
     */
    public static function estimates(): array
    {
        return [
            'zéro' => [0, 'moins d’une minute'],
            'moins d’une minute' => [59, 'moins d’une minute'],
            'une minute' => [60, 'environ 1 minute'],
            'arrondi à la minute inférieure' => [89, 'environ 1 minute'],
            'arrondi à la minute supérieure' => [90, 'environ 2 minutes'],
            'minutes' => [120, 'environ 2 minutes'],
            'une heure' => [3600, 'environ 60 minutes'],
        ];
    }

    #[DataProvider('estimates')]
    public function test_it_rounds_an_estimate_to_whole_minutes(int $seconds, string $expected): void
    {
        $this->assertSame($expected, Duration::approximate($seconds));
    }
}
