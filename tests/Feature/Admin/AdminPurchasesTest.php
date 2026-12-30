<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Enums\SubscriptionStatus;
use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\PurchaseIndex;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AdminStatistics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPurchasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_statistics_count_paid_purchases_and_sum_the_simulated_revenue_in_cents(): void
    {
        Purchase::factory()->create(['amount_cents' => 490]);
        Purchase::factory()->create(['amount_cents' => 1490]);
        Purchase::factory()->create(['amount_cents' => 2990, 'status' => PaymentStatus::Failed, 'paid_at' => null]);
        Purchase::factory()->create(['amount_cents' => 990, 'status' => PaymentStatus::Pending, 'paid_at' => null]);
        Purchase::factory()->create(['amount_cents' => 990, 'status' => PaymentStatus::Refunded]);
        Subscription::factory()->create();
        Subscription::factory()->cancelled()->create();
        Subscription::factory()->expired()->create();

        $purchases = app(AdminStatistics::class)->purchases();

        $this->assertSame(2, $purchases['paid']);
        $this->assertSame(1980, $purchases['revenueCents']);
        $this->assertSame(1, $purchases['failed']);
        $this->assertSame(1, $purchases['pending']);
        // Actif + résilié encore dans sa période payée ; l'expiré ne compte pas.
        $this->assertSame(2, $purchases['activeSubscriptions']);
    }

    public function test_the_statistics_are_zero_without_any_purchase(): void
    {
        $this->assertSame(
            ['paid' => 0, 'revenueCents' => 0, 'failed' => 0, 'pending' => 0, 'activeSubscriptions' => 0],
            app(AdminStatistics::class)->purchases(),
        );
    }

    public function test_the_dashboard_shows_the_purchase_figures_in_euros(): void
    {
        Purchase::factory()->create(['amount_cents' => 123456]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(Dashboard::class)
            ->assertSee('Achats payés')
            ->assertSee("1\u{202F}234,56\u{00A0}€")
            ->assertSee('Abonnements actifs')
            ->assertSee(route('admin.purchases.index', ['statut' => 'paid']), false);
    }

    public function test_the_list_shows_every_purchase_with_its_buyer(): void
    {
        $buyer = User::factory()->create(['name' => 'Camille Durand']);
        Purchase::factory()->for($buyer)->create(['label' => 'Pack de 200 requêtes', 'amount_cents' => 1490]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.purchases.index'))
            ->assertOk()
            ->assertSee('Pack de 200 requêtes')
            ->assertSee('Camille Durand')
            ->assertSee("14,90\u{00A0}€")
            ->assertSee('Payé');
    }

    public function test_the_list_filters_by_status_type_search_and_account(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Martin']);
        $bob = User::factory()->create(['name' => 'Bob Leroy']);
        Purchase::factory()->for($alice)->create(['label' => 'Pack alice payé']);
        Purchase::factory()->for($bob)->create(['label' => 'Pack bob échoué', 'status' => PaymentStatus::Failed, 'paid_at' => null]);
        Purchase::factory()->for($bob)->create(['label' => 'Abonnement bob', 'type' => PurchaseType::Subscription]);
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(PurchaseIndex::class)
            ->set('status', 'failed')
            ->assertSee('Pack bob échoué')->assertDontSee('Pack alice payé')
            ->set('status', '')->set('type', 'subscription')
            ->assertSee('Abonnement bob')->assertDontSee('Pack alice payé')
            ->set('type', '')->set('search', 'alice')
            ->assertSee('Pack alice payé')->assertDontSee('Pack bob échoué')
            ->set('search', '')->set('account', (string) $bob->id)
            ->assertSee('Pack bob échoué')->assertDontSee('Pack alice payé')
            ->call('clearAccount')
            ->assertSee('Pack alice payé');
    }

    public function test_an_unknown_filter_value_is_ignored(): void
    {
        Purchase::factory()->create(['label' => 'Pack visible']);

        Livewire::actingAs(User::factory()->admin()->create())->test(PurchaseIndex::class)
            ->set('status', 'nope')->set('type', 'nope')->set('account', 'abc')
            ->assertSee('Pack visible');
    }

    public function test_the_purchase_of_a_deleted_account_is_listed_without_error(): void
    {
        $purchase = Purchase::factory()->create(['label' => 'Pack orphelin']);
        $purchase->forceFill(['user_id' => null])->save();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.purchases.index'))
            ->assertOk()
            ->assertSee('Pack orphelin')
            ->assertSee('Compte supprimé');
    }

    public function test_a_regular_user_and_a_visitor_are_refused(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.purchases.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('admin.purchases.index'))->assertRedirect(route('login'));
    }

    public function test_the_user_page_links_to_the_purchases_of_the_account(): void
    {
        $buyer = User::factory()->create();
        Purchase::factory()->for($buyer)->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.users.show', $buyer))
            ->assertSee(route('admin.purchases.index', ['compte' => $buyer->id]), false);
    }

    public function test_the_purchases_tab_is_in_the_admin_navigation(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.index'))
            ->assertSee('href="'.route('admin.purchases.index').'"', false);
    }

    public function test_a_cancelled_subscription_still_usable_counts_as_active(): void
    {
        Subscription::factory()->create();
        Subscription::factory()->create(['status' => SubscriptionStatus::Cancelled, 'current_period_ends_at' => now()->addDays(3)]);
        Subscription::factory()->create(['status' => SubscriptionStatus::Cancelled, 'current_period_ends_at' => now()->subDay()]);

        $this->assertSame(2, app(AdminStatistics::class)->purchases()['activeSubscriptions']);
    }

    public function test_the_account_filter_names_the_account(): void
    {
        $buyer = User::factory()->create(['name' => 'Alice Martin']);
        Purchase::factory()->for($buyer)->create();

        Livewire::withQueryParams(['compte' => (string) $buyer->id])
            ->actingAs(User::factory()->admin()->create())
            ->test(PurchaseIndex::class)
            ->assertSee('Achats de')
            ->assertSee('Alice Martin')
            ->assertSee(route('admin.users.show', $buyer), false)
            ->assertDontSee('compte n° '.$buyer->id);
    }

    public function test_the_account_filter_of_a_deleted_account_says_so(): void
    {
        Livewire::withQueryParams(['compte' => '999'])
            ->actingAs(User::factory()->admin()->create())
            ->test(PurchaseIndex::class)
            ->assertSee('compte n° 999 (supprimé)');
    }

    public function test_the_table_only_appears_on_wide_screens_where_every_column_fits(): void
    {
        Purchase::factory()->create();

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(PurchaseIndex::class)
            ->assertSee('hidden overflow-x-auto rounded-card border border-line bg-surface xl:block', false)
            ->assertSee('space-y-3 xl:hidden', false);
    }

    public function test_a_very_long_name_cannot_widen_the_table(): void
    {
        $buyer = User::factory()->create(['name' => str_repeat('a', 250)]);
        Purchase::factory()->for($buyer)->create();

        $html = (string) $this->actingAs(User::factory()->admin()->create())->get(route('admin.purchases.index'))->getContent();

        $this->assertStringContainsString('class="link link-tap wrap-anywhere"', $html);
        $this->assertStringContainsString('relative mt-3 hidden overflow-x-auto', $html);
    }

    public function test_no_admin_table_breaks_long_words_with_break_words(): void
    {
        foreach (['user-index', 'document-index', 'purchase-index'] as $view) {
            $source = (string) file_get_contents(resource_path("views/livewire/admin/{$view}.blade.php"));

            $this->assertStringNotContainsString('break-words', $source, $view);
        }
    }
}
