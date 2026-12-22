<?php

namespace Tests\Feature\Theme;

use App\Enums\Theme;
use App\Models\User;
use App\Support\ThemePreference;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Thème appliqué dès le HTML rendu par le serveur (aucun « flash ») : Clair et Sombre
 * sont écrits dans <html data-theme>, Système est résolu par un court script en ligne
 * qui porte le nonce de la CSP.
 */
class ThemeRenderingTest extends TestCase
{
    use RefreshDatabase;

    private const SYSTEM_SCRIPT_MARKER = "matchMedia('(prefers-color-scheme: dark)')";

    /**
     * @return array<string, array{0: string}>
     */
    public static function guestPages(): array
    {
        return [
            'accueil' => ['home'],
            'connexion' => ['login'],
            'inscription' => ['register'],
            'mot de passe oublié' => ['password.request'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function userPages(): array
    {
        return [
            'documents' => ['documents.index'],
            'profil' => ['profile'],
            'tableau de bord' => ['dashboard'],
        ];
    }

    #[DataProvider('guestPages')]
    public function test_a_guest_cookie_dark_is_rendered_by_the_server(string $route): void
    {
        $this->withUnencryptedCookie(ThemePreference::COOKIE, 'dark')
            ->get(route($route))
            ->assertOk()
            ->assertSee('data-theme-preference="dark" data-theme="dark"', false)
            ->assertDontSee(self::SYSTEM_SCRIPT_MARKER, false);
    }

    #[DataProvider('guestPages')]
    public function test_a_guest_cookie_light_is_rendered_by_the_server(string $route): void
    {
        $this->withUnencryptedCookie(ThemePreference::COOKIE, 'light')
            ->get(route($route))
            ->assertSee('data-theme-preference="light" data-theme="light"', false)
            ->assertDontSee(self::SYSTEM_SCRIPT_MARKER, false);
    }

    #[DataProvider('guestPages')]
    public function test_without_a_choice_the_system_script_carries_the_csp_nonce(string $route): void
    {
        $response = $this->get(route($route));

        $this->assertSystemThemeScript($response);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidCookies(): array
    {
        return ['inconnu' => ['purple'], 'majuscules' => ['DARK'], 'injection' => ['dark" onload="alert(1)']];
    }

    #[DataProvider('invalidCookies')]
    public function test_an_invalid_cookie_is_ignored(string $value): void
    {
        $response = $this->withUnencryptedCookie(ThemePreference::COOKIE, $value)->get(route('login'));

        $this->assertSystemThemeScript($response);
        $response->assertDontSee('onload', false);
    }

    #[DataProvider('userPages')]
    public function test_the_account_choice_is_rendered_on_every_logged_in_page(string $route): void
    {
        $this->actingAs($this->userWithTheme(Theme::Dark))
            ->get(route($route))
            ->assertOk()
            ->assertSee('data-theme-preference="dark" data-theme="dark"', false)
            ->assertDontSee(self::SYSTEM_SCRIPT_MARKER, false);
    }

    public function test_the_account_choice_wins_over_the_cookie(): void
    {
        $this->actingAs($this->userWithTheme(Theme::Dark))
            ->withUnencryptedCookie(ThemePreference::COOKIE, 'light')
            ->get(route('profile'))
            ->assertSee('data-theme="dark"', false);
    }

    public function test_an_account_on_system_gets_the_script_even_with_a_cookie(): void
    {
        $response = $this->actingAs($this->userWithTheme(Theme::System))
            ->withUnencryptedCookie(ThemePreference::COOKIE, 'dark')
            ->get(route('profile'));

        $this->assertSystemThemeScript($response);
    }

    public function test_an_error_page_follows_the_guest_cookie(): void
    {
        $this->withUnencryptedCookie(ThemePreference::COOKIE, 'dark')
            ->get('/page-qui-n-existe-pas')
            ->assertNotFound()
            ->assertSee('data-theme="dark"', false);
    }

    /**
     * Un 404 levé par une page (document introuvable) passe par la session : le choix du
     * compte s'applique. Une adresse inconnue, elle, n'a que le cookie (test précédent).
     */
    public function test_an_error_page_raised_by_a_page_follows_the_account_choice(): void
    {
        $this->actingAs($this->userWithTheme(Theme::Light))
            ->withUnencryptedCookie(ThemePreference::COOKIE, 'dark')
            ->get(route('documents.show', 999999))
            ->assertNotFound()
            ->assertSee('data-theme="light"', false);
    }

    private function userWithTheme(Theme $theme): User
    {
        $user = User::factory()->create();
        $user->forceFill(['theme' => $theme])->save();

        return $user;
    }

    /**
     * Mode Système : aucun data-theme écrit par le serveur, et le script qui le pose
     * porte le nonce annoncé dans l'en-tête Content-Security-Policy.
     */
    private function assertSystemThemeScript(TestResponse $response): void
    {
        $matched = preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $matches);
        $this->assertSame(1, $matched, 'Nonce absent de la CSP.');

        $html = (string) $response->getContent();

        $this->assertStringContainsString('data-theme-preference="system"', $html);
        $this->assertDoesNotMatchRegularExpression('/<html[^>]*\sdata-theme="/', $html);
        $this->assertMatchesRegularExpression(
            '/<script nonce="'.preg_quote($matches[1], '/').'">[^<]*'.preg_quote(self::SYSTEM_SCRIPT_MARKER, '/').'/',
            $html,
        );
        // Les feuilles de style suivent <title> (absentes ici : withoutVite()) : le script vient avant.
        $this->assertLessThan(
            (int) strpos($html, '<title>'),
            (int) strpos($html, self::SYSTEM_SCRIPT_MARKER),
            'Le script doit précéder le titre et les feuilles de style pour éviter un flash.',
        );
    }
}
