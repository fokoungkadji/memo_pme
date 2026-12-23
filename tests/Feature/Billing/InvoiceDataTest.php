<?php

namespace Tests\Feature\Billing;

use App\Models\Purchase;
use App\Models\User;
use App\Support\InvoiceData;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InvoiceDataTest extends TestCase
{
    private function purchase(int $amountCents = 1490): Purchase
    {
        $user = User::factory()->make(['name' => 'Alice Martin', 'email' => 'alice@example.test']);
        $purchase = Purchase::factory()->make([
            'label' => 'Pack de 200 requêtes',
            'amount_cents' => $amountCents,
            'currency' => 'EUR',
            'paid_at' => Carbon::parse('2026-12-23 10:00:00', 'UTC'),
        ]);
        $purchase->setRelation('user', $user);

        return $purchase;
    }

    public function test_it_gathers_the_seller_customer_line_and_totals(): void
    {
        $data = InvoiceData::fromPurchase($this->purchase(), 'MEMO-2026-000001', Carbon::parse('2026-12-23 10:00:05', 'UTC'));

        $this->assertSame('MEMO-2026-000001', $data->number);
        $this->assertSame('Mémo_PME', $data->sellerName);
        $this->assertSame(['12 rue de l\'Exemple', '75000 Paris', 'France'], $data->sellerAddressLines);
        $this->assertSame('Alice Martin', $data->customerName);
        $this->assertSame('alice@example.test', $data->customerEmail);
        $this->assertSame('Pack de 200 requêtes', $data->designation);
        $this->assertSame(1, $data->quantity);
        $this->assertSame(1242, $data->unitPriceCents);
        $this->assertSame(248, $data->amounts->vatCents);
        $this->assertSame(1490, $data->amounts->totalCents);
        $this->assertSame(2000, $data->amounts->vatRateBasisPoints);
        $this->assertSame('EUR', $data->currency);
        $this->assertSame('Paiement simulé (démonstration)', $data->paymentMethod);
        $this->assertSame('2026-12-23T10:00:00+00:00', $data->soldAt->toIso8601String());
    }

    public function test_it_reads_the_vat_rate_from_the_config(): void
    {
        config(['billing.vat_rate_bp' => 550]);

        $data = InvoiceData::fromPurchase($this->purchase(1055), 'MEMO-2026-000001', now());

        $this->assertSame(1000, $data->unitPriceCents);
        $this->assertSame(55, $data->amounts->vatCents);
    }

    public function test_it_survives_a_round_trip_through_an_array(): void
    {
        $data = InvoiceData::fromPurchase($this->purchase(), 'MEMO-2026-000007', Carbon::parse('2026-12-23 10:00:05', 'UTC'));

        $copy = InvoiceData::fromArray($data->toArray());

        $this->assertEquals($data, $copy);
        $this->assertSame($data->toArray(), json_decode((string) json_encode($data->toArray()), true));
    }

    public function test_the_copy_does_not_follow_later_changes_of_the_config(): void
    {
        $data = InvoiceData::fromPurchase($this->purchase(), 'MEMO-2026-000001', now());
        $stored = $data->toArray();

        config(['billing.seller.name' => 'Autre société', 'billing.vat_rate_bp' => 1000]);

        $copy = InvoiceData::fromArray($stored);

        $this->assertSame('Mémo_PME', $copy->sellerName);
        $this->assertSame(2000, $copy->amounts->vatRateBasisPoints);
    }
}
