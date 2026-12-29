<?php

namespace Tests\Feature\Billing;

use App\Exceptions\SubscriptionAlreadyActiveException;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\SubscriptionService;
use App\Support\InvoiceData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Période affichée sur la facture d'un abonnement : le dernier jour est inclus (EN 16931, BT-74), donc
 * la veille du jour où commence la période suivante. La durée réelle de l'abonnement ne change pas.
 */
class BilledPeriodTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    private function subscribe(string $at): Purchase
    {
        $this->travelTo(CarbonImmutable::parse($at, 'UTC'));
        $purchase = app(PurchaseService::class)->start($this->user, 'monthly');
        app(PurchaseService::class)->complete($purchase);

        return $purchase->refresh();
    }

    private function renewAt(string $at): Purchase
    {
        $this->travelTo(CarbonImmutable::parse($at, 'UTC'));
        $this->assertSame(1, app(SubscriptionService::class)->renewDue());

        return Purchase::query()->latest('id')->firstOrFail();
    }

    /**
     * @return array{string, string}
     */
    private function billedDays(Purchase $purchase): array
    {
        $data = Invoice::query()->where('purchase_id', $purchase->id)->sole()->invoiceData();
        $day = fn (?CarbonImmutable $date): string => (string) $date?->setTimezone('Europe/Paris')->format('Y-m-d');

        return [$day($data->periodStartsAt), $day($data->periodEndsAt)];
    }

    private function cancel(): void
    {
        $this->assertTrue(app(SubscriptionService::class)->cancel($this->user));
    }

    public function test_two_periods_in_a_row_never_bill_the_same_day_twice(): void
    {
        $first = $this->subscribe('2026-12-29 10:00:00');
        $second = $this->renewAt('2027-01-29 10:20:00');

        $this->assertSame(['2026-12-29', '2027-01-28'], $this->billedDays($first));
        $this->assertSame(['2027-01-29', '2027-02-27'], $this->billedDays($second));
        // Seul l'affichage change : l'accès dure toujours jusqu'à la même heure.
        $this->assertSame('2027-01-29 10:00:00', $first->expires_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2027-02-28 10:00:00', $second->expires_at?->format('Y-m-d H:i:s'));
    }

    public function test_the_end_of_a_month_leaves_neither_a_gap_nor_an_overlap(): void
    {
        $january = $this->subscribe('2027-01-31 10:00:00');
        $february = $this->renewAt('2027-02-28 10:20:00');

        $this->assertSame('2027-02-28 10:00:00', $january->expires_at?->format('Y-m-d H:i:s'));
        $this->assertSame(['2027-01-31', '2027-02-27'], $this->billedDays($january));
        $this->assertSame(['2027-02-28', '2027-03-27'], $this->billedDays($february));
    }

    public function test_the_day_before_is_counted_in_paris_even_close_to_midnight(): void
    {
        // 23 h 30 UTC : déjà le lendemain à Paris.
        $first = $this->subscribe('2026-12-28 23:30:00');
        $second = $this->renewAt('2027-01-28 23:50:00');

        $this->assertSame(['2026-12-29', '2027-01-28'], $this->billedDays($first));
        $this->assertSame('2027-01-29', $this->billedDays($second)[0]);
    }

    public function test_the_change_to_summer_time_does_not_shift_the_last_day(): void
    {
        // Heure d'été le 28/03/2027 : payé le 28/02 à 23 h 30 (Paris), l'accès finit le 28/03 à 23 h 30.
        $purchase = $this->subscribe('2027-02-28 22:30:00');

        $this->assertFullAccess($purchase, '2027-03-28 21:30:00');
        $this->assertSame(['2027-02-28', '2027-03-27'], $this->billedDays($purchase));
    }

    public function test_a_winter_payment_just_after_midnight_in_paris_gives_a_full_month(): void
    {
        // Le 01/03 à 0 h 30 (Paris) est encore le 28/02 en UTC.
        $first = $this->subscribe('2027-02-28 23:30:00');

        $this->assertFullAccess($first, '2027-03-31 22:30:00');
        $this->assertSame(['2027-03-01', '2027-03-31'], $this->billedDays($first));

        $second = $this->renewAt('2027-03-31 23:00:00');

        $this->assertSame(['2027-04-01', '2027-04-30'], $this->billedDays($second));
    }

    public function test_a_summer_payment_just_after_midnight_in_paris_gives_a_full_month(): void
    {
        // Le 01/07 à 0 h 30 (Paris) est encore le 30/06 en UTC.
        $first = $this->subscribe('2027-06-30 22:30:00');

        $this->assertFullAccess($first, '2027-07-31 22:30:00');
        $this->assertSame(['2027-07-01', '2027-07-31'], $this->billedDays($first));
    }

    public function test_subscribing_again_before_the_end_of_the_period_is_refused_and_charges_nothing(): void
    {
        $first = $this->subscribe('2026-12-29 10:00:00');
        $this->cancel();
        $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00:00', 'UTC'));

        try {
            $again = app(PurchaseService::class)->start($this->user, 'monthly');
            app(PurchaseService::class)->complete($again);
            $this->fail('Un second abonnement pendant la période payée doit être refusé.');
        } catch (SubscriptionAlreadyActiveException) {
            $this->assertSame(1, Purchase::query()->where('status', 'paid')->count());
        }

        $this->assertSame('2027-01-29 10:00:00', $first->fresh()?->expires_at?->format('Y-m-d H:i:s'));
    }

    public function test_subscribing_again_on_the_day_it_ends_gives_a_full_month(): void
    {
        $first = $this->subscribe('2026-12-29 10:00:00');
        $this->cancel();
        $again = $this->subscribe('2027-01-29 15:00:00');

        $this->assertFullAccess($again, '2027-02-28 15:00:00');
        $this->assertSame('2027-01-28', $this->billedDays($first)[1]);
        $this->assertSame(['2027-01-29', '2027-02-27'], $this->billedDays($again));
    }

    public function test_subscribing_again_after_an_interruption_gives_and_bills_a_full_month_from_today(): void
    {
        $this->subscribe('2026-12-29 10:00:00');
        $this->cancel();
        $again = $this->subscribe('2027-02-08 15:00:00');

        $this->assertFullAccess($again, '2027-03-08 15:00:00');
        $this->assertSame(['2027-02-08', '2027-03-07'], $this->billedDays($again));
    }

    public function test_an_invoice_already_issued_keeps_its_period_as_it_was(): void
    {
        $stored = Invoice::query()->where('purchase_id', $this->subscribe('2026-12-29 10:00:00')->id)->sole()->data;
        $stored['period'] = ['starts_at' => '2026-12-24T20:13:07+00:00', 'ends_at' => '2027-01-24T20:13:07+00:00'];

        $this->assertSame('2027-01-24T20:13:07+00:00', InvoiceData::fromArray($stored)->periodEndsAt?->toIso8601String());
        $this->assertSame($stored['period'], InvoiceData::fromArray($stored)->toArray()['period']);
    }

    private function assertFullAccess(Purchase $purchase, string $end): void
    {
        $this->assertSame($end, $purchase->expires_at?->format('Y-m-d H:i:s'));
        $this->assertSame($end, Subscription::query()->where('purchase_id', $purchase->id)->sole()->current_period_ends_at->format('Y-m-d H:i:s'));
    }
}
