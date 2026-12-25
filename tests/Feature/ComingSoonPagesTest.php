<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pages de la barre latérale pas encore construites (aujourd'hui : l'administration, qui a ses
 * propres tests). Elles affichent « Bientôt disponible » avec les mêmes règles d'accès que les vraies
 * pages. L'administration a ses propres tests (tests/Feature/Admin).
 */
class ComingSoonPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_administration_page_is_refused_to_a_regular_user(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.index'))
            ->assertForbidden();
    }

    public function test_coming_soon_pages_require_a_verified_email(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('admin.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_coming_soon_pages_require_a_logged_in_user(): void
    {
        $this->get(route('admin.index'))->assertRedirect(route('login'));
    }
}
