<?php

namespace Tests\Feature\Billing;

use App\Contracts\PaymentGateway;
use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Enums\SubscriptionStatus;
use App\Events\PurchaseCompleted;
use App\Exceptions\SubscriptionAlreadyActiveException;
use App\Models\ActivityLog;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\SubscriptionService;
use App\Support\Offer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use RuntimeException;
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

    public function test_a_deactivated_account_is_not_charged_and_its_subscription_lapses(): void
    {
        $user = User::factory()->inactive()->create();
        $subscription = Subscription::factory()->due()->for($user)->create();

        $this->assertSame(0, $this->service()->renewDue());
        $this->assertSame(0, Purchase::query()->count());
        $this->assertSame(SubscriptionStatus::Expired, $subscription->fresh()->status);

        $user->forceFill(['is_active' => true])->save();
        $this->assertSame(0, $this->service()->renewDue());
    }

    public function test_the_billing_date_follows_the_previous_end_not_the_moment_of_the_job(): void
    {
        $this->travelTo(now()->startOfDay()->addHours(11));
        $end = now()->subMinutes(55);
        $subscription = Subscription::factory()->create(['started_at' => $end->copy()->subMonth(), 'current_period_ends_at' => $end]);

        $this->service()->renewDue();

        $this->assertTrue($subscription->fresh()->current_period_ends_at->equalTo($end->copy()->addMonthNoOverflow()));
    }

    public function test_after_a_long_interruption_the_period_restarts_from_today(): void
    {
        $subscription = Subscription::factory()->create(['started_at' => now()->subMonths(5), 'current_period_ends_at' => now()->subMonths(3)]);

        $this->service()->renewDue();

        $this->assertTrue($subscription->fresh()->current_period_ends_at->isFuture());
        $this->assertSame(1, Purchase::query()->count());
    }

    public function test_an_active_subscription_cannot_be_bought_again_while_it_waits_for_its_renewal(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->due()->for($user)->create();

        $this->expectException(SubscriptionAlreadyActiveException::class);

        app(PurchaseService::class)->start($user, 'monthly');
    }

    public function test_an_active_subscription_waiting_for_its_renewal_can_still_be_cancelled(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->due()->for($user)->create();

        $this->assertTrue($this->service()->cancel($user));
    }

    public function test_the_command_renews_and_reports(): void
    {
        Subscription::factory()->due()->count(2)->create();

        $this->artisan('billing:renew-subscriptions')
            ->expectsOutput('2 abonnements renouvelés.')
            ->assertSuccessful();

        $this->assertSame(2, Purchase::query()->count());
    }

    public function test_one_failing_renewal_does_not_stop_the_others(): void
    {
        $subscriptions = collect(range(1, 3))->map(
            fn (): Subscription => Subscription::factory()->due()->create(['requests_left' => 12]),
        );
        $failingUserId = $subscriptions[1]->user_id;
        $this->app->instance(PaymentGateway::class, new class($failingUserId) implements PaymentGateway
        {
            public function __construct(private int $failingUserId) {}

            public function createPayment(User $user, Offer $offer): string
            {
                return 'ref-'.$user->id;
            }

            public function charge(Purchase $purchase): bool
            {
                if ($purchase->user_id === $this->failingUserId) {
                    throw new RuntimeException('secret@example.test 3 rue des Essais');
                }

                return true;
            }
        });
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $message) use (&$logged): void {
            $logged[] = $message;
        });

        $this->assertSame(2, $this->service()->renewDue());

        $this->assertSame(300, $subscriptions[0]->fresh()->requests_left);
        $this->assertSame(12, $subscriptions[1]->fresh()->requests_left);
        $this->assertSame(SubscriptionStatus::Active, $subscriptions[1]->fresh()->status);
        $this->assertSame(300, $subscriptions[2]->fresh()->requests_left);
        $this->assertSame(0, Purchase::query()->where('user_id', $failingUserId)->count());
        $this->assertCount(1, $logged);
        $this->assertSame('error', $logged[0]->level);
        $context = $logged[0]->context;
        $this->assertSame(['subscription_id', 'exception', 'code', 'file', 'line'], array_keys($context));
        $this->assertSame($subscriptions[1]->id, $context['subscription_id']);
        $this->assertSame(RuntimeException::class, $context['exception']);
        $this->assertSame(__FILE__, $context['file']);
        $this->assertStringNotContainsString('secret', $logged[0]->message);
    }
}
