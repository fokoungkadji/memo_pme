<?php

namespace Tests\Unit;

use App\Enums\DocumentDateSource;
use App\Support\DocumentDate;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentDateTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function labels(): array
    {
        return [
            'premier du mois' => ['2026-03-01', '1er mars 2026'],
            'autre jour' => ['2026-03-09', '9 mars 2026'],
            'mois accentué' => ['2025-12-21', '21 décembre 2025'],
        ];
    }

    #[DataProvider('labels')]
    public function test_the_label_is_written_the_french_way(string $date, string $expected): void
    {
        $documentDate = new DocumentDate(CarbonImmutable::parse($date), DocumentDateSource::User);

        $this->assertSame($expected, $documentDate->label());
    }
}
