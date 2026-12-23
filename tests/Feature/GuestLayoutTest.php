<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pages invités (layout `components.layouts.guest`) : mise en page centrée, sans barre latérale.
 */
class GuestLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_pages_have_no_sidebar(): void
    {
        foreach (['home', 'login', 'register', 'password.request'] as $routeName) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertDontSee('id="sidebar"', false)
                ->assertDontSee('x-data="sidebar', false)
                ->assertSee('rounded-sheet', false);
        }
    }

    public function test_guest_pages_start_with_a_skip_link_to_their_content(): void
    {
        foreach (['home', 'login', 'register', 'password.request'] as $routeName) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertSeeInOrder(['<body', 'href="#contenu"', 'Aller au contenu', 'id="contenu"'], false)
                ->assertSee('tabindex="-1"', false);
        }
    }

    public function test_error_pages_start_with_a_skip_link_to_their_content(): void
    {
        $this->get('/page-qui-n-existe-pas')
            ->assertNotFound()
            ->assertSeeInOrder(['href="#contenu"', 'Aller au contenu', 'id="contenu"', 'Page introuvable'], false);
    }

    public function test_connected_pages_keep_their_skip_link(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('documents.index'))
            ->assertOk()
            ->assertSeeInOrder(['href="#contenu"', 'Aller au contenu', 'id="contenu"'], false);
    }

    public function test_error_pages_have_no_sidebar(): void
    {
        $this->get('/page-qui-n-existe-pas')
            ->assertNotFound()
            ->assertDontSee('id="sidebar"', false)
            ->assertSee('Page introuvable');
    }
}
