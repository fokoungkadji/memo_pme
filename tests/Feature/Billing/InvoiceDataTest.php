<?php

namespace Tests\Feature\Billing;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Models\Purchase;
use App\Models\User;
use App\Support\InvoiceData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InvoiceDataTest extends TestCase
{
    use RefreshDatabase;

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
        $this->assertSame('Mémo_PME Démonstration (société fictive)', $data->sellerName);
        $this->assertSame(['12 rue de l’Exemple', '75000 Paris', 'France'], $data->sellerAddressLines);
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

    public function test_a_credit_pack_has_no_billed_period(): void
    {
        $data = InvoiceData::fromPurchase($this->purchase(), 'MEMO-2026-000001', now());

        $this->assertNull($data->periodStartsAt);
        $this->assertNull($data->periodEndsAt);
    }

    public function test_a_subscription_keeps_its_billed_period(): void
    {
        $purchase = $this->purchase(1990);
        $purchase->type = PurchaseType::Subscription;
        $purchase->expires_at = Carbon::parse('2027-01-23 10:00:00', 'UTC');

        $data = InvoiceData::fromPurchase($purchase, 'MEMO-2026-000001', Carbon::parse('2026-12-23 10:00:05', 'UTC'));

        $this->assertSame('2026-12-23T10:00:00+00:00', $data->periodStartsAt?->toIso8601String());
        $this->assertSame('2027-01-22T10:00:00+00:00', $data->periodEndsAt?->toIso8601String());
        $this->assertEquals($data, InvoiceData::fromArray($data->toArray()));
    }

    public function test_a_first_subscription_period_starts_at_the_payment(): void
    {
        $purchase = $this->purchase(1990);
        $purchase->type = PurchaseType::Subscription;
        // Fin le 23/12 à 10 h, payé le 23/11 à 10 h 40 : la période commence au paiement, pas avant.
        $purchase->paid_at = Carbon::parse('2026-11-23 10:40:00', 'UTC');
        $purchase->expires_at = Carbon::parse('2026-12-23 10:00:00', 'UTC');

        $data = InvoiceData::fromPurchase($purchase, 'MEMO-2026-000001', now());

        $this->assertSame('2026-11-23T10:40:00+00:00', $data->periodStartsAt?->toIso8601String());
    }

    public function test_an_invoice_stored_before_the_period_existed_is_still_read(): void
    {
        $stored = InvoiceData::fromPurchase($this->purchase(), 'MEMO-2026-000001', now())->toArray();
        unset($stored['period']);

        $this->assertNull(InvoiceData::fromArray($stored)->periodStartsAt);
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

        $this->assertSame('Mémo_PME Démonstration (société fictive)', $copy->sellerName);
        $this->assertSame(2000, $copy->amounts->vatRateBasisPoints);
    }

    public function test_a_renewal_period_starts_where_the_previous_period_ended_not_when_the_renewal_ran(): void
    {
        $user = User::factory()->create();
        $this->paidSubscription($user, paidAt: '2026-12-23 23:30:00', expiresAt: '2027-01-23 23:30:00');
        // Le renouvellement passe toutes les heures : payé à 0 h 05, après la fin de la période.
        $renewal = $this->paidSubscription($user, paidAt: '2027-01-24 00:05:00', expiresAt: '2027-02-23 23:30:00');

        $data = InvoiceData::fromPurchase($renewal, 'MEMO-2027-000002', now());

        $this->assertSame('2027-01-23T23:30:00+00:00', $data->periodStartsAt?->toIso8601String());
        $this->assertSame('2027-02-22T23:30:00+00:00', $data->periodEndsAt?->toIso8601String());
    }

    public function test_a_renewal_after_a_long_interruption_starts_at_its_payment(): void
    {
        $user = User::factory()->create();
        $this->paidSubscription($user, paidAt: '2026-09-23 10:00:00', expiresAt: '2026-10-23 10:00:00');
        $renewal = $this->paidSubscription($user, paidAt: '2026-12-23 10:00:00', expiresAt: '2027-01-23 10:00:00');

        $data = InvoiceData::fromPurchase($renewal, 'MEMO-2026-000002', now());

        $this->assertSame('2026-12-23T10:00:00+00:00', $data->periodStartsAt?->toIso8601String());
    }

    private function paidSubscription(User $user, string $paidAt, string $expiresAt): Purchase
    {
        return Purchase::factory()->for($user)->create([
            'type' => PurchaseType::Subscription,
            'status' => PaymentStatus::Paid,
            'paid_at' => Carbon::parse($paidAt, 'UTC'),
            'expires_at' => Carbon::parse($expiresAt, 'UTC'),
        ]);
    }
}
