<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pages de la barre latérale pas encore construites : Assistant, Crédits et achats,
 * Administration. Elles affichent « Bientôt disponible » avec les mêmes règles
 * d'accès que les vraies pages.
 */
class ComingSoonPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_assistant_page_is_coming_soon(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('assistant'))
            ->assertOk()
            ->assertSee('<title>Assistant — ', false)
            ->assertSee('Bientôt disponible')
            ->assertSee('href="'.route('documents.index').'"', false)
            ->assertSee('href="'.route('assistant').'" aria-current="page"', false);
    }

    public function test_the_credits_page_is_coming_soon(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('credits.index'))
            ->assertOk()
            ->assertSee('<title>Crédits et achats — ', false)
            ->assertSee('Bientôt disponible')
            ->assertSee('href="'.route('credits.index').'" aria-current="page"', false);
    }

    public function test_the_administration_page_is_refused_to_a_regular_user(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.index'))
            ->assertForbidden();
    }

    public function test_the_administration_page_is_coming_soon_for_an_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Bientôt disponible')
            ->assertSee('href="'.route('admin.index').'" aria-current="page"', false);
    }

    public function test_coming_soon_pages_require_a_verified_email(): void
    {
        $user = User::factory()->unverified()->create();

        foreach (['assistant', 'credits.index'] as $routeName) {
            $this->actingAs($user)->get(route($routeName))->assertRedirect(route('verification.notice'));
        }
    }

    public function test_coming_soon_pages_require_a_logged_in_user(): void
    {
        foreach (['assistant', 'credits.index', 'admin.index'] as $routeName) {
            $this->get(route($routeName))->assertRedirect(route('login'));
        }
    }
}
