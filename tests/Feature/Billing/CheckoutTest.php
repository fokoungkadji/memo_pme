<?php

namespace Tests\Feature\Billing;

use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Livewire\Credits\Checkout;
use App\Models\ActivityLog;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function pendingPurchase(User $user, string $offer = 'pack-50'): Purchase
    {
        return app(PurchaseService::class)->start($user, $offer);
    }

    private function userWithoutCredits(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['credits_balance' => 0])->save();

        return $user;
    }

    public function test_the_checkout_page_is_clearly_a_simulation_and_has_no_card_field(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user);

        $response = $this->actingAs($user)->get(route('credits.checkout', $purchase));

        $response->assertOk()
            ->assertSee('Simulation de démonstration')
            ->assertSee('Simuler un paiement réussi')
            ->assertSee('Simuler un échec')
            ->assertSee('Pack de 50 requêtes')
            ->assertSee("4,90\u{00A0}€");
        // Le formulaire de déconnexion de la barre latérale a un champ caché : on ne regarde que le contenu de la page.
        $content = $this->between((string) $response->getContent(), '<main id="contenu"', '</main>');
        $this->assertStringNotContainsString('<input', $content);
        $this->assertStringNotContainsString('cc-number', (string) $response->getContent());
    }

    public function test_a_successful_payment_adds_the_credits_and_redirects(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user);

        Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id])
            ->call('succeed')
            ->assertRedirect(route('credits.index'));

        $this->assertSame(50, $user->fresh()->credits_balance);
        $this->assertSame(PaymentStatus::Paid, $purchase->fresh()->status);
        $this->assertNotNull($purchase->fresh()->paid_at);
        $this->assertTrue(ActivityLog::query()->where('action', ActivityAction::PurchaseCompleted)->where('user_id', $user->id)->exists());
    }

    public function test_clicking_twice_credits_only_once(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user);
        $component = Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id]);

        $component->call('succeed')->call('succeed');

        $this->assertSame(50, $user->fresh()->credits_balance);
        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::PurchaseCompleted)->count());
    }

    public function test_reloading_the_page_after_payment_shows_it_is_done_and_offers_no_button(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user);
        app(PurchaseService::class)->complete($purchase);

        $this->actingAs($user)->get(route('credits.checkout', $purchase))
            ->assertOk()
            ->assertSee('Ce paiement est déjà traité')
            ->assertDontSee('Simuler un paiement réussi');

        $component = Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id]);
        $component->call('succeed');

        $this->assertSame(50, $user->fresh()->credits_balance);
    }

    public function test_a_failed_payment_adds_nothing(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user);

        Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id])
            ->call('fail')
            ->assertRedirect(route('credits.index'));

        $this->assertSame(0, $user->fresh()->credits_balance);
        $this->assertSame(PaymentStatus::Failed, $purchase->fresh()->status);
        $this->assertTrue(ActivityLog::query()->where('action', ActivityAction::PurchaseFailed)->where('user_id', $user->id)->exists());
    }

    public function test_a_failed_purchase_cannot_be_paid_afterwards(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user);
        $component = Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id]);

        $component->call('fail')->call('succeed');

        $this->assertSame(0, $user->fresh()->credits_balance);
        $this->assertSame(PaymentStatus::Failed, $purchase->fresh()->status);
    }

    public function test_the_subscription_payment_starts_the_subscription(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user, 'monthly');

        Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id])->call('succeed');

        $subscription = Subscription::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(300, $subscription->requests_left);
        $this->assertSame(0, $user->fresh()->credits_balance);
        $this->assertTrue(ActivityLog::query()->where('action', ActivityAction::SubscriptionStarted)->exists());
    }

    public function test_another_user_gets_a_not_found_page_and_cannot_validate_the_purchase(): void
    {
        $owner = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($owner);
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->get(route('credits.checkout', $purchase))->assertNotFound();
        $this->actingAs($intruder)->get(route('credits.checkout', $purchase->id + 1000))->assertNotFound();

        $this->assertSame(PaymentStatus::Pending, $purchase->fresh()->status);
        $this->assertSame(0, $owner->fresh()->credits_balance);
    }

    public function test_an_admin_cannot_open_or_validate_the_purchase_of_another_account(): void
    {
        $purchase = $this->pendingPurchase($this->userWithoutCredits());

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('credits.checkout', $purchase))
            ->assertNotFound();
    }

    public function test_the_purchase_id_cannot_be_changed_from_the_browser(): void
    {
        $mine = $this->pendingPurchase($this->userWithoutCredits());
        $other = $this->pendingPurchase($this->userWithoutCredits());

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($mine->user)->test(Checkout::class, ['purchase' => $mine->id])
            ->set('purchaseId', $other->id);
    }

    public function test_a_forged_request_for_another_purchase_is_refused_by_the_policy(): void
    {
        $owner = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($owner);

        $this->assertFalse(User::factory()->create()->can('pay', $purchase));
        $this->assertFalse(User::factory()->admin()->create()->can('pay', $purchase));
        $this->assertTrue($owner->can('pay', $purchase));
        $this->assertFalse(User::factory()->inactive()->create()->can('pay', $purchase));
    }

    public function test_the_purchase_of_a_deleted_account_belongs_to_nobody(): void
    {
        $purchase = Purchase::factory()->create(['status' => PaymentStatus::Pending, 'paid_at' => null]);
        $purchase->forceFill(['user_id' => null])->save();

        $this->assertFalse(User::factory()->create()->can('pay', $purchase));
        $this->assertFalse(app(PurchaseService::class)->complete($purchase));
    }

    public function test_a_second_subscription_confirmation_is_refused_with_a_message(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user, 'monthly');
        Subscription::factory()->for($user)->create();

        Livewire::actingAs($user)->test(Checkout::class, ['purchase' => $purchase->id])
            ->call('succeed')
            ->assertHasErrors('payment')
            ->assertNoRedirect();

        $this->assertSame(PaymentStatus::Pending, $purchase->fresh()->status);
    }

    public function test_an_unverified_account_cannot_open_the_checkout(): void
    {
        $user = User::factory()->unverified()->create();
        $purchase = Purchase::factory()->for($user)->create(['status' => PaymentStatus::Pending, 'paid_at' => null]);

        $this->actingAs($user)->get(route('credits.checkout', $purchase))->assertRedirect(route('verification.notice'));
    }

    private function between(string $html, string $start, string $end): string
    {
        $from = strpos($html, $start);
        $to = strpos($html, $end, (int) $from);

        return substr($html, (int) $from, $to === false ? null : $to - (int) $from);
    }

    public function test_the_static_simulation_notice_is_not_announced_as_an_alert(): void
    {
        $user = $this->userWithoutCredits();
        $purchase = $this->pendingPurchase($user);

        $content = $this->between((string) $this->actingAs($user)->get(route('credits.checkout', $purchase))->getContent(), '<main id="contenu"', '</main>');

        $this->assertMatchesRegularExpression('/role="note"[^>]*>\s*<svg[^>]*>.*?<\/svg>\s*<div[^>]*>\s*<strong class="font-semibold">Simulation de démonstration/s', $content);
        $this->assertStringNotContainsString('role="alert"', $content);
    }
}
