<?php

namespace Tests\Feature\Billing;

use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Enums\SubscriptionStatus;
use App\Events\PurchaseCompleted;
use App\Models\ActivityLog;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class SubscriptionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): SubscriptionService
    {
        return app(SubscriptionService::class);
    }

    public function test_cancelling_keeps_the_quota_usable_until_the_end_of_the_period(): void
    {
        $user = User::factory()->create();
        $subscription = Subscription::factory()->for($user)->create(['requests_left' => 120]);

        $this->assertTrue($this->service()->cancel($user));

        $subscription->refresh();
        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->status);
        $this->assertNotNull($subscription->cancelled_at);
        $this->assertSame(120, $subscription->requests_left);
        $this->assertTrue(Subscription::query()->usable()->whereKey($subscription->id)->exists());
        $this->assertSame(ActivityAction::SubscriptionCancelled, ActivityLog::query()->where('user_id', $user->id)->firstOrFail()->action);
    }

    public function test_cancelling_without_a_subscription_does_nothing(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->for($user)->expired()->create();
        Subscription::factory()->cancelled()->create();

        $this->assertFalse($this->service()->cancel($user));
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_cancelling_twice_logs_once(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->for($user)->create();

        $this->service()->cancel($user);
        $this->assertFalse($this->service()->cancel($user));

        $this->assertSame(1, ActivityLog::query()->count());
    }

    public function test_one_account_cannot_cancel_the_subscription_of_another(): void
    {
        $other = Subscription::factory()->create();

        $this->assertFalse($this->service()->cancel(User::factory()->create()));
        $this->assertSame(SubscriptionStatus::Active, $other->fresh()->status);
    }

    public function test_renewal_resets_the_quota_moves_the_period_and_creates_the_monthly_purchase(): void
    {
        Event::fake([PurchaseCompleted::class]);
        $user = User::factory()->create();
        $subscription = Subscription::factory()->due()->for($user)->create(['requests_left' => 12]);

        $renewed = $this->service()->renewDue();

        $subscription->refresh();
        $this->assertSame(1, $renewed);
        $this->assertSame(300, $subscription->requests_left);
        $this->assertSame(SubscriptionStatus::Active, $subscription->status);
        $this->assertTrue($subscription->current_period_ends_at->isFuture());

        $purchase = Purchase::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(PurchaseType::Subscription, $purchase->type);
        $this->assertSame(PaymentStatus::Paid, $purchase->status);
        $this->assertSame(990, $purchase->amount_cents);
        $this->assertNotNull($purchase->paid_at);
        $this->assertSame($purchase->id, $subscription->purchase_id);
        Event::assertDispatchedTimes(PurchaseCompleted::class, 1);
    }

    public function test_renewal_is_idempotent(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->due()->for($user)->create();

        $this->service()->renewDue();
        $secondRun = $this->service()->renewDue();

        $this->assertSame(0, $secondRun);
        $this->assertSame(1, Purchase::query()->count());
    }

    public function test_renewal_is_logged(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->due()->for($user)->create();

        $this->service()->renewDue();

        $actions = ActivityLog::query()->where('user_id', $user->id)->pluck('action')->all();
        $this->assertContains(ActivityAction::SubscriptionRenewed, $actions);
        $this->assertContains(ActivityAction::PurchaseCompleted, $actions);
    }

    public function test_a_subscription_still_running_or_already_cancelled_is_not_renewed(): void
    {
        Subscription::factory()->create();
        $cancelled = Subscription::factory()->cancelled()->create(['current_period_ends_at' => now()->subMinute(), 'requests_left' => 9]);

        $renewed = $this->service()->renewDue();

        $this->assertSame(0, $renewed);
        $this->assertSame(0, Purchase::query()->count());
        $this->assertSame(SubscriptionStatus::Expired, $cancelled->fresh()->status);
        $this->assertSame(9, $cancelled->fresh()->requests_left);
    }

    public function test_a_deactivated_account_is_not_charged(): void
    {
        $user = User::factory()->inactive()->create();
        Subscription::factory()->due()->for($user)->create();

        $this->assertSame(0, $this->service()->renewDue());
        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_the_command_renews_and_reports(): void
    {
        Subscription::factory()->due()->count(2)->create();

        $this->artisan('billing:renew-subscriptions')
            ->expectsOutput('2 abonnements renouvelés.')
            ->assertSuccessful();

        $this->assertSame(2, Purchase::query()->count());
    }
}
