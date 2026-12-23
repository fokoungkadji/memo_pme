<?php

namespace Tests\Feature\Billing;

use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Enums\SubscriptionStatus;
use App\Events\PurchaseCompleted;
use App\Exceptions\InvalidOfferException;
use App\Exceptions\SubscriptionAlreadyActiveException;
use App\Models\ActivityLog;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class PurchaseServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): PurchaseService
    {
        return app(PurchaseService::class);
    }

    private function userWithoutCredits(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['credits_balance' => 0])->save();

        return $user;
    }

    public function test_starting_a_purchase_reads_the_amount_and_credits_from_the_config(): void
    {
        $user = User::factory()->create();

        $purchase = $this->service()->start($user, 'pack-200');

        $this->assertSame(PaymentStatus::Pending, $purchase->status);
        $this->assertSame(PurchaseType::CreditPack, $purchase->type);
        $this->assertSame(200, $purchase->credits);
        $this->assertSame(1490, $purchase->amount_cents);
        $this->assertSame('EUR', $purchase->currency);
        $this->assertSame($user->id, $purchase->user_id);
        $this->assertNull($purchase->paid_at);
        $this->assertStringStartsWith('sim_', $purchase->payment_reference);
    }

    public function test_choosing_the_same_offer_again_resumes_the_pending_purchase(): void
    {
        $user = User::factory()->create();

        $first = $this->service()->start($user, 'pack-50');
        $second = $this->service()->start($user, 'pack-50');
        $other = $this->service()->start($user, 'pack-200');

        $this->assertSame($first->id, $second->id);
        $this->assertNotSame($first->id, $other->id);
        $this->assertSame(2, Purchase::query()->count());
    }

    public function test_a_paid_or_failed_purchase_is_not_resumed(): void
    {
        $user = User::factory()->create();
        $first = $this->service()->start($user, 'pack-50');
        $this->service()->fail($first);

        $second = $this->service()->start($user, 'pack-50');

        $this->assertNotSame($first->id, $second->id);
    }

    public function test_a_pending_purchase_at_an_old_price_is_not_resumed(): void
    {
        $user = User::factory()->create();
        $old = $this->service()->start($user, 'pack-50');
        config(['billing.packs.pack-50.price_cents' => 590]);

        $new = $this->service()->start($user, 'pack-50');

        $this->assertNotSame($old->id, $new->id);
        $this->assertSame(590, $new->amount_cents);
    }

    public function test_an_unknown_offer_is_refused_and_creates_nothing(): void
    {
        $user = User::factory()->create();

        try {
            $this->service()->start($user, 'pack-gratuit');
            $this->fail('Une offre inconnue doit être refusée.');
        } catch (InvalidOfferException) {
        }

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_a_successful_payment_adds_the_credits_once_even_when_confirmed_twice(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->service()->start($user, 'pack-50');

        $first = $this->service()->complete($purchase);
        $second = $this->service()->complete($purchase);
        $third = $this->service()->complete(Purchase::query()->findOrFail($purchase->id));

        $this->assertTrue($first);
        $this->assertFalse($second);
        $this->assertFalse($third);
        $this->assertSame(50, $user->fresh()->credits_balance);
        $this->assertSame(PaymentStatus::Paid, $purchase->fresh()->status);
        $this->assertNotNull($purchase->fresh()->paid_at);
    }

    public function test_the_completed_event_is_dispatched_once(): void
    {
        Event::fake([PurchaseCompleted::class]);
        $purchase = $this->service()->start($this->userWithoutCredits(), 'pack-50');

        $this->service()->complete($purchase);
        $this->service()->complete($purchase);

        Event::assertDispatchedTimes(PurchaseCompleted::class, 1);
    }

    public function test_a_failed_payment_adds_no_credit_and_cannot_be_confirmed_afterwards(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->service()->start($user, 'pack-50');

        $this->assertTrue($this->service()->fail($purchase));
        $this->assertFalse($this->service()->complete($purchase));

        $this->assertSame(0, $user->fresh()->credits_balance);
        $this->assertSame(PaymentStatus::Failed, $purchase->fresh()->status);
        $this->assertNull($purchase->fresh()->paid_at);
    }

    public function test_a_paid_purchase_cannot_become_failed(): void
    {
        $purchase = $this->service()->start($this->userWithoutCredits(), 'pack-50');
        $this->service()->complete($purchase);

        $this->assertFalse($this->service()->fail($purchase));
        $this->assertSame(PaymentStatus::Paid, $purchase->fresh()->status);
    }

    public function test_a_stale_copy_of_a_paid_purchase_cannot_credit_again(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->service()->start($user, 'pack-50');
        $stale = Purchase::query()->findOrFail($purchase->id);

        $this->service()->complete($purchase);
        $this->service()->complete($stale);

        $this->assertSame(50, $user->fresh()->credits_balance);
    }

    public function test_a_paid_subscription_purchase_starts_the_subscription(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(10));
        $user = User::factory()->create();
        $purchase = $this->service()->start($user, 'monthly');

        $this->service()->complete($purchase);

        $subscription = Subscription::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertSame(300, $subscription->requests_left);
        $this->assertSame(300, $subscription->requests_per_period);
        $this->assertTrue($subscription->started_at->equalTo(now()));
        $this->assertTrue($subscription->current_period_ends_at->equalTo(now()->addMonthNoOverflow()));
        $this->assertSame($purchase->id, $subscription->purchase_id);
        $this->assertTrue($purchase->fresh()->expires_at->equalTo($subscription->current_period_ends_at));
        $this->assertSame(0, $user->fresh()->credits_balance);
    }

    public function test_a_second_subscription_cannot_be_started_or_confirmed_while_one_is_running(): void
    {
        $user = User::factory()->create();
        $pending = $this->service()->start($user, 'monthly');
        $this->service()->start($user, 'pack-50');

        Subscription::factory()->for($user)->create();

        try {
            $this->service()->start($user, 'monthly');
            $this->fail('Un second abonnement doit être refusé.');
        } catch (SubscriptionAlreadyActiveException) {
        }

        try {
            $this->service()->complete($pending);
            $this->fail('La confirmation d’un second abonnement doit être refusée.');
        } catch (SubscriptionAlreadyActiveException) {
        }

        $this->assertSame(PaymentStatus::Pending, $pending->fresh()->status);
        $this->assertSame(1, Subscription::query()->count());
    }

    public function test_a_credit_pack_can_be_bought_while_subscribed(): void
    {
        $user = $this->userWithoutCredits();
        Subscription::factory()->for($user)->create();

        $this->service()->complete($this->service()->start($user, 'pack-50'));

        $this->assertSame(50, $user->fresh()->credits_balance);
    }

    public function test_each_outcome_is_written_to_the_journal_without_free_text(): void
    {
        $user = $this->userWithoutCredits();

        $this->service()->complete($this->service()->start($user, 'pack-50'));
        $this->service()->fail($this->service()->start($user, 'pack-200'));
        $this->service()->complete($this->service()->start($user, 'monthly'));

        $actions = ActivityLog::query()->where('user_id', $user->id)->orderBy('id')->pluck('action')->all();

        $this->assertSame([
            ActivityAction::PurchaseCompleted,
            ActivityAction::PurchaseFailed,
            ActivityAction::SubscriptionStarted,
            ActivityAction::PurchaseCompleted,
        ], $actions);
        $this->assertSame(['id', 'user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'channel', 'ip_address', 'created_at'], array_keys(ActivityLog::query()->firstOrFail()->getAttributes()));
    }
}
