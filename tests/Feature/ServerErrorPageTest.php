<?php

namespace Tests\Feature;

use App\Enums\Theme;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * La page 500 s'affiche en français, dans le style de l'application, même quand la base de données
 * ou le stockage des sessions (la base, en production) ne répond plus : elle ne lit alors ni le
 * compte, ni la session ; le thème vient du cookie `theme`. Aucun style en ligne (bloqué par la CSP).
 */
class ServerErrorPageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * La transaction des tests reste sur la vraie connexion : la connexion par défaut est remplacée
     * par une base injoignable pendant le test.
     *
     * @var list<string>
     */
    protected array $connectionsToTransact = ['mariadb'];

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
    }

    public function test_the_500_page_is_rendered_when_the_database_is_unreachable_for_a_signed_in_session(): void
    {
        $user = User::factory()->create(['theme' => Theme::Light]);
        $this->makeDatabaseUnreachable();

        $response = $this->withSession([Auth::guard('web')->getName() => $user->id])
            ->withUnencryptedCookie('theme', 'dark')
            ->get('/documents');

        $this->assertFrenchServerErrorPage($response);
        $response->assertSee('data-theme="dark"', false);
    }

    public function test_the_500_page_is_rendered_when_the_session_store_is_unreachable(): void
    {
        $this->makeDatabaseUnreachable();
        config(['session.driver' => 'database', 'session.connection' => 'unreachable']);

        $response = $this->withUnencryptedCookie('theme', 'light')->get('/connexion');

        $this->assertFrenchServerErrorPage($response);
        $response->assertSee('data-theme="light"', false);
    }

    public function test_without_a_theme_cookie_the_500_page_follows_the_device_setting(): void
    {
        $this->makeDatabaseUnreachable();
        config(['session.driver' => 'database', 'session.connection' => 'unreachable']);

        $response = $this->get('/connexion');

        $this->assertFrenchServerErrorPage($response);
        $response->assertSee('data-theme-preference="system"', false)
            ->assertSee('prefers-color-scheme', false);
    }

    private function makeDatabaseUnreachable(): void
    {
        config([
            'database.connections.unreachable' => [...config('database.connections.mariadb'), 'host' => '127.0.0.1', 'port' => 1],
            'database.default' => 'unreachable',
        ]);
    }

    private function assertFrenchServerErrorPage(TestResponse $response): void
    {
        $response->assertStatus(500)
            ->assertSee('<html lang="fr"', false)
            ->assertSee('Une erreur est survenue')
            ->assertSee('rounded-sheet', false)
            ->assertSee('data-standalone-theme-picker', false)
            ->assertDontSee('style=', false)
            ->assertDontSee('Oops')
            ->assertDontSee('An Error Occurred');
    }
}
