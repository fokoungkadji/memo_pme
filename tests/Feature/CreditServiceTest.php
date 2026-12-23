<?php

namespace Tests\Feature;

use App\Enums\CreditSource;
use App\Exceptions\InsufficientCreditsException;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CreditServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): CreditService
    {
        return app(CreditService::class);
    }

    private function userWith(int $free, int $credits): User
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => $free, 'credits_balance' => $credits])->save();

        return $user;
    }

    public function test_a_new_account_gets_the_free_requests_of_the_config(): void
    {
        config(['billing.free_requests' => 7]);

        $this->assertSame(7, User::factory()->create()->fresh()->free_requests_left);
    }

    public function test_it_consumes_free_requests_then_the_subscription_then_credits(): void
    {
        $user = $this->userWith(free: 1, credits: 1);
        Subscription::factory()->for($user)->create(['requests_left' => 1]);

        $sources = [
            $this->service()->consumeRequest($user),
            $this->service()->consumeRequest($user),
            $this->service()->consumeRequest($user),
        ];

        $this->assertSame([CreditSource::Free, CreditSource::Subscription, CreditSource::Credits], $sources);
        $this->assertSame(0, $user->fresh()->free_requests_left);
        $this->assertSame(0, $user->fresh()->credits_balance);
        $this->assertSame(0, Subscription::query()->firstOrFail()->requests_left);
    }

    public function test_it_refuses_when_nothing_is_left(): void
    {
        $user = $this->userWith(free: 0, credits: 0);

        $this->expectException(InsufficientCreditsException::class);

        $this->service()->consumeRequest($user);
    }

    public function test_a_refusal_changes_no_balance(): void
    {
        $user = $this->userWith(free: 0, credits: 0);

        try {
            $this->service()->consumeRequest($user);
        } catch (InsufficientCreditsException) {
        }

        $this->assertSame(0, $user->fresh()->free_requests_left);
        $this->assertSame(0, $user->fresh()->credits_balance);
    }

    public function test_an_expired_or_ended_subscription_is_ignored(): void
    {
        $user = $this->userWith(free: 0, credits: 0);
        Subscription::factory()->for($user)->expired()->create(['requests_left' => 50]);
        Subscription::factory()->for($user)->cancelled()->create(['requests_left' => 50, 'current_period_ends_at' => now()->subSecond()]);

        $this->assertFalse($this->service()->canMakeRequest($user));
        $this->expectException(InsufficientCreditsException::class);

        $this->service()->consumeRequest($user);
    }

    public function test_an_active_subscription_stays_usable_until_the_renewal_has_run(): void
    {
        $user = $this->userWith(free: 0, credits: 5);
        Subscription::factory()->for($user)->create(['requests_left' => 2, 'current_period_ends_at' => now()->subMinutes(10)]);

        $this->assertSame(CreditSource::Subscription, $this->service()->consumeRequest($user));
        $this->assertSame(5, $user->fresh()->credits_balance);
    }

    public function test_a_cancelled_subscription_is_usable_until_the_end_of_its_period(): void
    {
        $user = $this->userWith(free: 0, credits: 0);
        Subscription::factory()->for($user)->cancelled()->create(['requests_left' => 2]);

        $this->assertSame(CreditSource::Subscription, $this->service()->consumeRequest($user));
    }

    public function test_the_subscription_of_another_account_is_never_used(): void
    {
        $user = $this->userWith(free: 0, credits: 0);
        Subscription::factory()->create(['requests_left' => 50]);

        $this->assertFalse($this->service()->canMakeRequest($user));
    }

    public function test_a_stale_model_cannot_consume_a_credit_twice(): void
    {
        $user = $this->userWith(free: 0, credits: 1);
        $stale = User::query()->findOrFail($user->id);

        $this->service()->consumeRequest($user);

        $this->expectException(InsufficientCreditsException::class);

        $this->service()->consumeRequest($stale);
    }

    public function test_the_balance_reports_each_source(): void
    {
        $user = $this->userWith(free: 3, credits: 4);
        $subscription = Subscription::factory()->for($user)->create(['requests_left' => 5]);

        $balance = $this->service()->balance($user);

        $this->assertSame(3, $balance->freeRequests);
        $this->assertSame(5, $balance->subscriptionRequests);
        $this->assertSame(4, $balance->credits);
        $this->assertSame(12, $balance->total());
        $this->assertTrue($subscription->current_period_ends_at->equalTo($balance->subscriptionEndsAt));
    }

    public function test_it_adds_credits_and_refuses_a_non_positive_quantity(): void
    {
        $user = $this->userWith(free: 0, credits: 2);

        $this->service()->addCredits($user, 50);

        $this->assertSame(52, $user->fresh()->credits_balance);

        foreach ([0, -5] as $invalid) {
            try {
                $this->service()->addCredits($user, $invalid);
                $this->fail('Une quantité non positive doit être refusée.');
            } catch (InvalidArgumentException) {
            }
        }

        $this->assertSame(52, $user->fresh()->credits_balance);
    }

    public function test_a_refund_gives_the_request_back_to_its_source(): void
    {
        $user = $this->userWith(free: 0, credits: 0);
        Subscription::factory()->for($user)->create(['requests_left' => 0]);

        $this->service()->refundRequest($user, CreditSource::Free);
        $this->service()->refundRequest($user, CreditSource::Subscription);
        $this->service()->refundRequest($user, CreditSource::Credits);

        $this->assertSame(1, $user->fresh()->free_requests_left);
        $this->assertSame(1, $user->fresh()->credits_balance);
        $this->assertSame(1, Subscription::query()->firstOrFail()->requests_left);
    }

    public function test_a_refund_cannot_push_the_subscription_above_its_quota(): void
    {
        $user = $this->userWith(free: 0, credits: 0);
        Subscription::factory()->for($user)->create(['requests_per_period' => 300, 'requests_left' => 300]);

        $this->service()->refundRequest($user, CreditSource::Subscription);

        $this->assertSame(300, Subscription::query()->firstOrFail()->requests_left);
        $this->assertSame(0, $user->fresh()->credits_balance);
    }

    public function test_a_refund_of_a_vanished_subscription_becomes_a_credit(): void
    {
        $user = $this->userWith(free: 0, credits: 0);

        $this->service()->refundRequest($user, CreditSource::Subscription);

        $this->assertSame(1, $user->fresh()->credits_balance);
    }
}
