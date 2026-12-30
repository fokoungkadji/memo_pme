<?php

namespace Tests\Feature;

use App\Livewire\Admin\ShowUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Cohérence de l'interface (recette stricte, étape 8) : on parle de « requêtes » partout, les
 * dates de la fiche admin ont la même forme, la barre repliée garde le nom et les soldes, les
 * packs tiennent sur une ligne dès 768 px, et le lien d'évitement reste le premier élément des
 * pages d'authentification (pas d'autofocus).
 */
class InterfaceConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_balances_speak_of_requests_everywhere(): void
    {
        $user = User::factory()->create();

        $page = $this->actingAs($user)->get(route('credits.index'))->assertOk();
        $main = (string) str($page->getContent())->after('<main')->before('</main>');

        $this->assertStringContainsString('Requêtes achetées', $main);
        $this->assertStringContainsString('Packs de requêtes', $main);
        $this->assertStringContainsString('consommées en dernier', $main);
        $this->assertStringNotContainsString('consommés', $main);
        $this->assertDoesNotMatchRegularExpression('/\bcrédits?\b/iu', str_replace('Requêtes et achats', '', $main));

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ShowUser::class, ['user' => $user->id])
            ->assertSee('Requêtes achetées')
            ->assertSee('Requêtes offertes')
            ->assertDontSee('Requêtes gratuites');
    }

    public function test_the_admin_dashboard_names_lockouts_like_the_journal(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.index'))
            ->assertSee('Connexions bloquées (24 h)')
            ->assertDontSee('Verrouillages');
    }

    public function test_the_admin_account_page_writes_both_dates_the_same_way(): void
    {
        $user = User::factory()->create([
            'created_at' => Carbon::parse('2026-12-23 16:10:00', 'UTC'),
            'email_verified_at' => Carbon::parse('2026-12-23 16:23:00', 'UTC'),
        ]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ShowUser::class, ['user' => $user->id])
            ->assertSeeInOrder(['Email validé', 'le', '23/12/2026 à 17:23', 'Inscription', 'le', '23/12/2026 à 17:10'])
            ->assertDontSee('Inscrit le');
    }

    public function test_the_password_change_forms_ask_for_the_new_password(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile'))
            ->assertSee('Nouveau mot de passe')
            ->assertSee('Confirmer le nouveau mot de passe');

        $this->app['auth']->forgetGuards();

        $this->get(route('register'))
            ->assertSee('>Mot de passe</label>', false)
            ->assertDontSee('Nouveau mot de passe');
    }

    public function test_the_collapsed_sidebar_keeps_the_initial_name_and_balances(): void
    {
        $user = User::factory()->create(['name' => 'élodie Martin']);
        $user->forceFill(['credits_balance' => 50, 'free_requests_left' => 10])->save();

        $html = (string) $this->actingAs($user)->get(route('documents.index'))->getContent();
        $badge = (string) str($html)->after('x-data="userBadge"')->before('</a>');

        $this->assertStringContainsString('>É</span>', $badge);
        $this->assertStringContainsString('élodie Martin', $badge);
        $this->assertStringContainsString('50 requêtes achetées', $badge);
        $this->assertStringContainsString('10 requêtes offertes', $badge);
        $this->assertStringContainsString('collapsed:flex', $badge);
    }

    public function test_the_three_packs_share_one_row_from_768_pixels(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('credits.index'))
            ->assertSee('grid grid-cols-1 gap-3 md:grid-cols-3', false)
            ->assertDontSee('sm:grid-cols-2 lg:grid-cols-3', false);
    }

    public function test_authentication_pages_do_not_move_the_focus_past_the_skip_link(): void
    {
        foreach (['login', 'register', 'password.request'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('autofocus', false);
        }
    }
}
