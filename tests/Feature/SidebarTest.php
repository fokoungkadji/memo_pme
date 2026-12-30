<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Barre latérale des pages connectées (layout `components.layouts.app`).
 */
class SidebarTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_logged_in_user_sees_the_sidebar_with_every_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('documents.index'))
            ->assertOk()
            ->assertSee('id="sidebar"', false)
            ->assertSee('x-data="sidebar(false)"', false)
            ->assertSee('href="'.route('documents.index').'"', false)
            ->assertSee('href="'.route('assistant').'"', false)
            ->assertSee('href="'.route('credits.index').'"', false)
            ->assertSee('href="'.route('profile').'"', false)
            ->assertSeeInOrder(['Documents', 'Assistant', 'Requêtes et achats', 'Profil']);
    }

    public function test_the_administration_link_is_hidden_from_a_regular_user(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('documents.index'))
            ->assertDontSee('href="'.route('admin.index').'"', false)
            ->assertDontSee('Administration');
    }

    public function test_the_administration_link_is_shown_to_an_active_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('documents.index'))
            ->assertSee('href="'.route('admin.index').'"', false)
            ->assertSee('Administration');
    }

    public function test_the_current_page_is_marked_as_active(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile'))
            ->assertSee('href="'.route('profile').'" aria-current="page"', false)
            ->assertDontSee('href="'.route('documents.index').'" aria-current="page"', false);
    }

    public function test_a_document_page_keeps_the_documents_link_active(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertSee('href="'.route('documents.index').'" aria-current="page"', false);
    }

    public function test_the_bottom_of_the_sidebar_shows_the_user_credits_and_logout(): void
    {
        $user = User::factory()->create(['name' => 'Alice Martin']);
        $user->forceFill(['credits_balance' => 12, 'free_requests_left' => 1])->save();

        $html = (string) $this->actingAs($user)->get(route('documents.index'))->getContent();
        $sidebar = $this->between($html, 'id="sidebar"', '</aside>');

        $this->assertStringContainsString('Alice Martin', $sidebar);
        $this->assertStringContainsString('12 requêtes achetées', $sidebar);
        $this->assertStringContainsString('1 requête offerte', $sidebar);
        $this->assertStringContainsString('action="'.route('logout').'"', $sidebar);
        $this->assertStringContainsString('name="_token"', $sidebar);
    }

    public function test_the_sidebar_groups_thousands_and_speaks_of_requests_like_the_credits_page(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['credits_balance' => 1650, 'free_requests_left' => 2])->save();

        $html = (string) $this->actingAs($user)->get(route('documents.index'))->getContent();
        $sidebar = $this->between($html, 'id="sidebar"', '</aside>');

        $this->assertStringContainsString("1\u{202F}650 requêtes achetées", $sidebar);
        $this->assertStringContainsString('2 requêtes offertes', $sidebar);
        $this->assertStringNotContainsString('question', $sidebar);
    }

    public function test_small_screens_open_the_sidebar_with_a_menu_button(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('documents.index'))
            ->assertSee('aria-controls="sidebar"', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('x-trap.noscroll.noautofocus.noreturn="mobileOpen"', false)
            ->assertSee('Fermer le menu')
            ->assertSee('Menu');
    }

    public function test_the_menu_button_and_the_panel_can_be_reached_to_move_the_focus(): void
    {
        $html = (string) $this->actingAs(User::factory()->create())->get(route('documents.index'))->getContent();

        $this->assertMatchesRegularExpression('/<button[^>]*x-ref="menuButton"/s', $html);
        $this->assertMatchesRegularExpression('/<aside id="sidebar"[^>]*x-ref="panel"/s', $html);
        $this->assertStringContainsString('<nav aria-label="Menu principal"', $html);
    }

    public function test_the_sidebar_scrolls_on_short_screens_but_not_as_a_rail(): void
    {
        $html = (string) $this->actingAs(User::factory()->create())->get(route('documents.index'))->getContent();

        $this->assertMatchesRegularExpression('/<aside id="sidebar"[^>]*class="[^"]*\boverflow-y-auto\b/s', $html);
        $this->assertMatchesRegularExpression('/<aside id="sidebar"[^>]*class="[^"]*\bcollapsed:overflow-visible\b/s', $html);
    }

    public function test_a_skip_link_leads_to_the_main_content(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('documents.index'))
            ->assertSee('href="#contenu"', false)
            ->assertSee('<main id="contenu"', false);
    }

    public function test_the_sidebar_starts_collapsed_when_the_cookie_says_so(): void
    {
        $this->actingAs(User::factory()->create())
            ->withUnencryptedCookie('sidebar', '1')
            ->get(route('documents.index'))
            ->assertSee('x-data="sidebar(true)"', false)
            ->assertSee('data-collapsed="true"', false)
            ->assertSee('Agrandir le menu');
    }

    public function test_any_other_cookie_value_keeps_the_sidebar_open(): void
    {
        $this->actingAs(User::factory()->create())
            ->withUnencryptedCookie('sidebar', '"><script>alert(1)</script>')
            ->get(route('documents.index'))
            ->assertSee('x-data="sidebar(false)"', false)
            ->assertSee('data-collapsed="false"', false)
            ->assertSee('Réduire le menu')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    /**
     * Une requête par cas : Livewire retient, pour tout le processus, qu'il a déjà
     * rendu ses scripts, et n'en mettrait plus dans une deuxième page du même test.
     */
    #[DataProvider('pagesWithoutLivewireComponent')]
    public function test_pages_without_a_livewire_component_still_load_alpine_for_the_sidebar(string $routeName): void
    {
        $html = (string) $this->actingAs(User::factory()->create())->get(route($routeName))->getContent();

        $this->assertSame(1, preg_match_all('/<script[^>]+livewire[^>]*\.js/', $html), "Scripts Livewire absents ou en double sur {$routeName}");
    }

    public function test_a_page_with_a_livewire_component_loads_its_scripts_only_once(): void
    {
        $html = (string) $this->actingAs(User::factory()->create())->get(route('documents.index'))->getContent();

        $this->assertSame(1, preg_match_all('/<script[^>]+livewire[^>]*\.js/', $html));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pagesWithoutLivewireComponent(): array
    {
        return [
            'tableau de bord' => ['dashboard'],
            'assistant' => ['assistant'],
            'crédits' => ['credits.index'],
        ];
    }

    public function test_the_old_header_menu_is_gone(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('documents.index'))
            ->assertDontSee('id="mobile-menu"', false)
            ->assertDontSee('x-data="mobileMenu"', false);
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
