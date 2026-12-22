<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Pages invités (layout `components.layouts.guest`) : mise en page centrée, sans barre latérale.
 */
class GuestLayoutTest extends TestCase
{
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

    public function test_error_pages_have_no_sidebar(): void
    {
        $this->get('/page-qui-n-existe-pas')
            ->assertNotFound()
            ->assertDontSee('id="sidebar"', false)
            ->assertSee('Page introuvable');
    }
}
