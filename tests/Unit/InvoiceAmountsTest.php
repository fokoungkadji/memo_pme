<?php

namespace Tests\Unit;

use App\Support\InvoiceAmounts;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InvoiceAmountsTest extends TestCase
{
    /**
     * @return array<string, array{int, int, int, int}>
     */
    public static function knownAmounts(): array
    {
        return [
            'pack 4,90 € à 20 %' => [490, 2000, 408, 82],
            'pack 14,90 € à 20 %' => [1490, 2000, 1242, 248],
            'pack 29,90 € à 20 %' => [2990, 2000, 2492, 498],
            'abonnement 9,90 € à 20 %' => [990, 2000, 825, 165],
            'taux réduit 5,5 %' => [1055, 550, 1000, 55],
            'taux zéro' => [1234, 0, 1234, 0],
            'montant nul' => [0, 2000, 0, 0],
        ];
    }

    #[DataProvider('knownAmounts')]
    public function test_it_splits_a_gross_amount_into_net_and_vat(int $gross, int $rateBasisPoints, int $net, int $vat): void
    {
        $amounts = InvoiceAmounts::fromGross($gross, $rateBasisPoints);

        $this->assertSame($net, $amounts->subtotalCents);
        $this->assertSame($vat, $amounts->vatCents);
        $this->assertSame($gross, $amounts->totalCents);
        $this->assertSame($rateBasisPoints, $amounts->vatRateBasisPoints);
    }

    public function test_net_plus_vat_always_equals_the_gross_amount(): void
    {
        foreach ([0, 550, 1000, 2000] as $rate) {
            for ($gross = 0; $gross <= 20000; $gross++) {
                $amounts = InvoiceAmounts::fromGross($gross, $rate);

                $this->assertSame($gross, $amounts->subtotalCents + $amounts->vatCents);
                $this->assertGreaterThanOrEqual(0, $amounts->vatCents);
            }
        }
    }

    public function test_it_formats_the_vat_rate_in_french(): void
    {
        $this->assertSame('20 %', InvoiceAmounts::fromGross(100, 2000)->vatRateLabel());
        $this->assertSame('5,5 %', InvoiceAmounts::fromGross(100, 550)->vatRateLabel());
        $this->assertSame('0 %', InvoiceAmounts::fromGross(100, 0)->vatRateLabel());
    }

    public function test_it_refuses_a_negative_amount_or_rate(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InvoiceAmounts::fromGross(-1, 2000);
    }

    public function test_it_refuses_a_negative_rate(): void
    {
        $this->expectException(InvalidArgumentException::class);

        InvoiceAmounts::fromGross(100, -1);
    }
}
