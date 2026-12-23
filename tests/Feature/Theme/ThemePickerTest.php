<?php

namespace Tests\Feature\Theme;

use App\Enums\Theme;
use App\Models\User;
use App\Support\ThemePreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sélecteurs du thème (<x-theme-picker>) : barre latérale, page Profil, pages invitées.
 * Le choix en cours est annoncé (aria-pressed) dès le rendu du serveur.
 */
class ThemePickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sidebar_has_a_theme_menu_showing_the_current_choice(): void
    {
        $this->actingAs($this->userWithTheme(Theme::Dark))
            ->get(route('documents.index'))
            ->assertSee('x-data="themeMenu(\'dark\')"', false)
            ->assertSee('aria-controls="theme-menu" aria-expanded="false"', false)
            ->assertSee('id="theme-menu"', false)
            ->assertSeeInOrder(['Thème : ', 'Sombre'])
            ->assertSee('value="dark" aria-pressed="true"', false)
            ->assertSee('value="light" aria-pressed="false"', false);
    }

    public function test_the_profile_page_offers_the_three_themes(): void
    {
        $this->actingAs($this->userWithTheme(Theme::Light))
            ->get(route('profile'))
            ->assertSee('Apparence')
            ->assertSee('aria-label="Thème de l’interface"', false)
            ->assertSeeInOrder(['Clair', 'Sombre', 'Système'])
            ->assertSee('value="light" aria-pressed="true"', false)
            ->assertSee('value="system" aria-pressed="false"', false);
    }

    public function test_every_picker_is_a_form_with_a_csrf_token(): void
    {
        $html = (string) $this->actingAs(User::factory()->create())->get(route('profile'))->getContent();

        $forms = substr_count($html, 'action="'.url('/theme').'"');

        // Un dans le menu de la barre latérale, un dans la carte « Apparence ».
        $this->assertSame(2, $forms);
        $this->assertMatchesRegularExpression('#action="'.preg_quote(url('/theme'), '#').'"[^>]*>\s*<input type="hidden" name="_token"#', $html);
    }

    public function test_a_guest_page_has_a_compact_picker_with_accessible_names(): void
    {
        $this->withUnencryptedCookie(ThemePreference::COOKIE, 'system')
            ->get(route('login'))
            ->assertSee('action="'.url('/theme').'"', false)
            ->assertSee('value="system" aria-pressed="true"', false)
            ->assertSee('title="Sombre"', false)
            ->assertSee('<span class="sr-only">Sombre</span>', false);
    }

    private function userWithTheme(Theme $theme): User
    {
        $user = User::factory()->create();
        $user->forceFill(['theme' => $theme])->save();

        return $user;
    }
}
