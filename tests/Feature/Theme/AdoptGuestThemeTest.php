<?php

namespace Tests\Feature\Theme;

use App\Enums\Theme;
use App\Models\User;
use App\Support\ThemePreference;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Un invité qui choisit un thème puis crée son compte le garde : le nouveau compte
 * adopte le cookie `theme`. À la connexion d'un compte existant, le compte l'emporte.
 */
class AdoptGuestThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_account_adopts_the_theme_chosen_as_a_guest(): void
    {
        $user = User::factory()->create();
        request()->cookies->set(ThemePreference::COOKIE, 'dark');

        event(new Registered($user));

        $this->assertSame(Theme::Dark, $user->refresh()->theme);
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function ignoredCookies(): array
    {
        return ['absent' => [null], 'inconnu' => ['purple']];
    }

    #[DataProvider('ignoredCookies')]
    public function test_without_a_valid_guest_choice_the_new_account_stays_on_system(?string $cookie): void
    {
        $user = User::factory()->create();

        if ($cookie !== null) {
            request()->cookies->set(ThemePreference::COOKIE, $cookie);
        }

        event(new Registered($user));

        $this->assertSame(Theme::System, $user->refresh()->theme);
    }

    public function test_logging_in_keeps_the_theme_of_the_account(): void
    {
        $user = User::factory()->create(['password' => 'MotDePasse2026A']);
        $user->forceFill(['theme' => Theme::Light])->save();

        $this->withUnencryptedCookie(ThemePreference::COOKIE, 'dark')
            ->actingAs($user)
            ->get(route('profile'))
            ->assertSee('data-theme="light"', false);

        $this->assertSame(Theme::Light, $user->refresh()->theme);
    }
}
