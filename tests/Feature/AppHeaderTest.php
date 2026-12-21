<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppHeaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_small_screens_get_a_collapsible_menu(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('x-data="mobileMenu"', false)
            ->assertSee('aria-controls="mobile-menu"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('id="mobile-menu"', false)
            ->assertSee('x-cloak', false)
            ->assertSee('Menu');
    }

    public function test_the_mobile_menu_links_to_every_page_of_the_header(): void
    {
        $html = (string) $this->actingAs(User::factory()->create())->get(route('dashboard'))->getContent();

        $menu = $this->between($html, 'id="mobile-menu"', '</nav>');

        $this->assertStringContainsString(route('documents.index'), $menu);
        $this->assertStringContainsString(route('profile'), $menu);
        $this->assertStringContainsString('action="'.route('logout').'"', $menu);
        $this->assertStringContainsString('name="_token"', $menu);
    }

    public function test_the_full_header_still_shows_the_user_name_on_larger_screens(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Alice Martin']))
            ->get(route('dashboard'))
            ->assertSee('Alice Martin')
            ->assertSee('Mes documents')
            ->assertSee('Se déconnecter');
    }

    private function between(string $html, string $start, string $end): string
    {
        $from = strpos($html, $start);
        $this->assertNotFalse($from, "Repère introuvable : {$start}");
        $to = strpos($html, $end, $from);
        $this->assertNotFalse($to, "Repère introuvable : {$end}");

        return substr($html, $from, $to - $from);
    }
}
