<?php

namespace Tests\Feature\Billing;

use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Livewire\Credits\CreditsPage;
use App\Models\ActivityLog;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class CreditsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_shows_the_balance_of_each_source_and_the_offers_in_euros(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => 3, 'credits_balance' => 42])->save();
        Subscription::factory()->for($user)->create(['requests_left' => 17]);

        $this->actingAs($user)
            ->get(route('credits.index'))
            ->assertOk()
            ->assertSee('<title>Requêtes et achats — ', false)
            ->assertSeeInOrder(['Requêtes disponibles', '62'])
            ->assertSee('Pack de 50 requêtes')
            ->assertSee("4,90\u{00A0}€")
            ->assertSee("14,90\u{00A0}€")
            ->assertSee("29,90\u{00A0}€")
            ->assertSee('300 requêtes par mois')
            ->assertSee('Paiement de démonstration')
            ->assertDontSee('numéro de carte', false)
            ->assertSee('href="'.route('credits.index').'" aria-current="page"', false);
    }

    public function test_the_page_has_no_card_field_at_all(): void
    {
        $html = (string) $this->actingAs(User::factory()->create())->get(route('credits.index'))->getContent();

        $this->assertStringNotContainsString('autocomplete="cc-', $html);
        $this->assertStringNotContainsString('<input', $this->between($html, '<main id="contenu"', '</main>'));
    }

    public function test_choosing_a_pack_creates_a_pending_purchase_from_the_config_and_opens_the_checkout(): void
    {
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(CreditsPage::class)->call('choose', 'pack-200');

        $purchase = Purchase::query()->where('user_id', $user->id)->firstOrFail();
        $component->assertRedirect(route('credits.checkout', $purchase));
        $this->assertSame(PaymentStatus::Pending, $purchase->status);
        $this->assertSame(200, $purchase->credits);
        $this->assertSame(1490, $purchase->amount_cents);
        $this->assertSame(0, $user->fresh()->credits_balance);
    }

    public function test_an_unknown_offer_is_refused(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(CreditsPage::class)
            ->call('choose', 'pack-1')
            ->assertHasErrors('offer')
            ->assertNoRedirect();

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_the_form_cannot_set_the_amount_or_the_credits(): void
    {
        $component = Livewire::actingAs(User::factory()->create())->test(CreditsPage::class);

        foreach (['amountCents', 'credits', 'price', 'status'] as $property) {
            try {
                $component->set($property, 1);
                $this->fail("La propriété {$property} ne doit pas exister.");
            } catch (\Throwable) {
                $this->addToAssertionCount(1);
            }
        }

        // Seuls la pagination et les messages de la page (verrouillés) sont des propriétés publiques.
        $this->assertSame([], array_diff(array_keys($component->instance()->all()), ['paginators', 'flashMessages']));
    }

    public function test_a_second_subscription_cannot_be_chosen_while_one_is_running(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->for($user)->create();

        Livewire::actingAs($user)->test(CreditsPage::class)
            ->assertDontSee('Souscrire à l’abonnement')
            ->assertSee('Résilier l’abonnement')
            ->call('choose', 'monthly')
            ->assertHasErrors('offer');

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_cancelling_the_subscription_keeps_it_usable_and_says_so(): void
    {
        $user = User::factory()->create();
        $subscription = Subscription::factory()->for($user)->create();

        Livewire::actingAs($user)->test(CreditsPage::class)
            ->call('cancelSubscription')
            ->assertRedirect(route('credits.index'));

        $this->assertSame(SubscriptionStatus::Cancelled, $subscription->fresh()->status);
        $this->assertTrue(ActivityLog::query()->where('action', ActivityAction::SubscriptionCancelled)->where('user_id', $user->id)->exists());

        $this->actingAs($user)->get(route('credits.index'))
            ->assertSee('Résilié : utilisable jusqu’à la fin de la période')
            ->assertDontSee('Résilier l’abonnement');
    }

    public function test_the_history_lists_only_my_purchases(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->for($user)->create(['label' => 'Pack de 50 crédits (mien)']);
        Purchase::factory()->create(['label' => 'Pack secret d’un autre']);

        $this->actingAs($user)->get(route('credits.index'))
            ->assertSee('Pack de 50 crédits (mien)')
            ->assertDontSee('Pack secret d’un autre');
    }

    public function test_a_pending_purchase_can_be_resumed_from_the_history(): void
    {
        $user = User::factory()->create();
        $purchase = Purchase::factory()->for($user)->create(['status' => PaymentStatus::Pending, 'paid_at' => null]);

        $this->actingAs($user)->get(route('credits.index'))
            ->assertSee(route('credits.checkout', $purchase))
            ->assertSee('En attente');
    }

    public function test_the_sidebar_shows_the_subscription_requests(): void
    {
        $user = User::factory()->create();
        Subscription::factory()->for($user)->create(['requests_left' => 12]);

        $this->actingAs($user)->get(route('documents.index'))->assertSee('12 requêtes d’abonnement');
    }

    public function test_choosing_too_often_is_limited(): void
    {
        $user = User::factory()->create();
        $component = Livewire::actingAs($user)->test(CreditsPage::class);

        for ($i = 0; $i < (int) config('billing.actions_per_minute'); $i++) {
            $component->call('choose', 'pack-50')->assertHasNoErrors();
        }

        $component->call('choose', 'pack-50')->assertHasErrors('offer');
        $this->assertSame(1, Purchase::query()->count());
    }

    public function test_an_unverified_account_cannot_open_the_page(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('credits.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_a_visitor_is_sent_to_the_login_page(): void
    {
        $this->get(route('credits.index'))->assertRedirect(route('login'));
    }

    public function test_a_page_past_the_end_shows_the_last_page_instead_of_an_empty_history(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->count(11)->for($user)->create();

        Livewire::withQueryParams(['page' => 999])
            ->actingAs($user)
            ->test(CreditsPage::class)
            ->assertDontSee('Aucun achat pour le moment.')
            ->assertViewHas('purchases', fn ($purchases): bool => $purchases->currentPage() === 2 && $purchases->count() === 1);
    }

    public function test_an_address_past_the_last_page_is_corrected_to_the_last_page(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->count(11)->for($user)->create();

        $this->actingAs($user)->get(route('credits.index', ['page' => 999]))
            ->assertRedirect(route('credits.index', ['page' => 2]));

        $this->actingAs($user)->get(route('credits.index', ['page' => 2]))->assertOk();
    }

    public function test_an_address_past_the_end_of_a_single_page_history_drops_the_page_number(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->for($user)->create();
        session()->flash('status', 'Paiement accepté pour le test.');

        $this->actingAs($user)->get(route('credits.index', ['page' => 999]))
            ->assertRedirect(route('credits.index'))
            ->assertSessionHas('status', 'Paiement accepté pour le test.');
    }

    public function test_the_flash_message_survives_the_refresh_that_waits_for_an_invoice(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->for($user)->create();
        session()->flash('status', 'Paiement accepté pour le test.');

        $component = Livewire::actingAs($user)
            ->test(CreditsPage::class)
            ->assertSee('Paiement accepté pour le test.');

        // Requête suivante (wire:poll) : le message flash n'est plus dans la session.
        session()->forget('status');

        $component->call('$refresh')
            ->assertSee('Paiement accepté pour le test.');
    }

    public function test_the_flash_messages_cannot_be_changed_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs(User::factory()->create())
            ->test(CreditsPage::class)
            ->set('flashMessages', [['type' => 'success', 'text' => 'Faux message']]);
    }

    public function test_an_offer_identifier_that_is_not_a_string_is_refused_without_a_server_error(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(CreditsPage::class)
            ->call('choose', ['pack-50'])
            ->assertHasErrors('offer')
            ->assertNoRedirect();

        $this->assertSame(0, Purchase::query()->count());
    }

    public function test_the_history_shows_when_the_purchase_was_paid(): void
    {
        $user = User::factory()->create();
        $purchase = Purchase::factory()->for($user)->create(['paid_at' => '2026-12-23 12:15:00']);
        $purchase->forceFill(['created_at' => '2026-12-23 12:12:00'])->save();

        Livewire::actingAs($user)->test(CreditsPage::class)
            ->assertSee('23/12/2026 à 13:15')
            ->assertDontSee('23/12/2026 à 13:12');
    }

    public function test_the_pagination_buttons_are_44_pixels_high_below_the_large_breakpoint(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->count(11)->for($user)->create();

        Livewire::actingAs($user)->test(CreditsPage::class)
            ->assertSee('min-h-11 min-w-11', false)
            ->assertSee('lg:min-h-10 lg:min-w-10', false)
            ->assertDontSee('inline-flex min-h-10', false);
    }

    private function between(string $html, string $start, string $end): string
    {
        $from = strpos($html, $start);
        $to = strpos($html, $end, (int) $from);

        return substr($html, (int) $from, $to === false ? null : $to - (int) $from);
    }
}
