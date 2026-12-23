<?php

namespace Tests\Feature\Theme;

use App\Enums\Theme;
use App\Models\User;
use App\Support\ThemePreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Enregistrement du thème choisi (POST /theme) : dans le compte pour un utilisateur
 * connecté, dans le cookie `theme` pour tout le monde. Le jeton CSRF est vérifié
 * dans tests/Feature/Security/CsrfProtectionTest.php.
 */
class ThemeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_account_follows_the_system_theme(): void
    {
        $this->assertSame(Theme::System, User::factory()->create()->refresh()->theme);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function themes(): array
    {
        return ['clair' => ['light'], 'sombre' => ['dark'], 'système' => ['system']];
    }

    #[DataProvider('themes')]
    public function test_a_logged_in_user_saves_the_theme_in_the_account(string $theme): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('theme.update'), ['theme' => $theme])
            ->assertNoContent()
            ->assertCookie(ThemePreference::COOKIE, $theme, encrypted: false);

        $this->assertSame($theme, $user->refresh()->theme->value);
    }

    public function test_a_guest_receives_only_the_cookie(): void
    {
        $this->postJson(route('theme.update'), ['theme' => 'dark'])
            ->assertNoContent()
            ->assertCookie(ThemePreference::COOKIE, 'dark', encrypted: false);
    }

    /**
     * Le sélecteur autonome des pages d'erreur (sans session) réécrit ce cookie en JavaScript :
     * un cookie HttpOnly ne pourrait pas être remplacé par le navigateur.
     */
    public function test_the_theme_cookie_can_be_rewritten_by_the_error_page_picker(): void
    {
        $cookie = $this->postJson(route('theme.update'), ['theme' => 'dark'])->getCookie(ThemePreference::COOKIE, decrypt: false);

        $this->assertNotNull($cookie);
        $this->assertFalse($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidThemes(): array
    {
        return [
            'inconnu' => ['purple'],
            'vide' => [''],
            'tableau' => [['dark']],
            'majuscules' => ['DARK'],
        ];
    }

    #[DataProvider('invalidThemes')]
    public function test_an_unknown_theme_is_refused_and_nothing_is_saved(mixed $theme): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('theme.update'), ['theme' => $theme])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme')
            ->assertCookieMissing(ThemePreference::COOKIE);

        $this->assertSame(Theme::System, $user->refresh()->theme);
    }

    public function test_without_javascript_the_form_returns_to_the_page_it_was_sent_from(): void
    {
        $this->from(route('login'))
            ->post(route('theme.update'), ['theme' => 'dark'])
            ->assertRedirect(route('login'))
            ->assertCookie(ThemePreference::COOKIE, 'dark', encrypted: false);
    }

    public function test_a_referer_from_another_site_is_never_followed(): void
    {
        $this->withHeader('Referer', 'https://evil.example/phishing')
            ->post(route('theme.update'), ['theme' => 'dark'])
            ->assertRedirect(route('home'));
    }

    public function test_a_refused_form_also_ignores_a_foreign_referer(): void
    {
        $this->withHeader('Referer', 'https://evil.example/phishing')
            ->post(route('theme.update'), ['theme' => 'purple'])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('theme');
    }

    public function test_a_referer_from_another_port_of_the_same_host_is_never_followed(): void
    {
        $this->withHeader('Referer', 'http://localhost:8080/autre-service')
            ->post(route('theme.update'), ['theme' => 'dark'])
            ->assertRedirect(route('home'));
    }

    public function test_a_deactivated_account_cannot_change_its_theme(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)->post(route('theme.update'), ['theme' => 'dark']);

        $this->assertSame(Theme::System, $user->refresh()->theme);
        $this->assertGuest();
    }

    public function test_the_route_replays_the_session_checks_of_logged_in_pages(): void
    {
        $middleware = app('router')->getRoutes()->getByName('theme.update')?->gatherMiddleware() ?? [];

        $this->assertContains('auth.session', $middleware);
        $this->assertContains('active', $middleware);
    }

    public function test_the_route_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < ThemePreference::UPDATES_PER_MINUTE; $attempt++) {
            $this->postJson(route('theme.update'), ['theme' => 'dark'])->assertNoContent();
        }

        $this->postJson(route('theme.update'), ['theme' => 'dark'])->assertTooManyRequests();
    }
}
