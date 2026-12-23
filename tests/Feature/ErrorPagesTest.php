<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Chaque code d'erreur que Laravel peut renvoyer à un navigateur a une page française, dans la mise
 * en page de l'application, sans page brute de Symfony ni mot anglais.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{int, string}>
     */
    public static function statusCodes(): array
    {
        return [
            '401' => [401, 'Connexion requise'],
            '402' => [402, 'Paiement requis'],
            '403' => [403, 'Accès refusé'],
            '404' => [404, 'Page introuvable'],
            '405' => [405, 'Action non autorisée'],
            '408 (modèle 4xx)' => [408, 'Demande impossible'],
            '413' => [413, 'Envoi trop volumineux'],
            '419' => [419, 'Session expirée'],
            '422 (modèle 4xx)' => [422, 'Demande impossible'],
            '429' => [429, 'Trop de requêtes'],
            '500' => [500, 'Une erreur est survenue'],
            '502 (modèle 5xx)' => [502, 'Une erreur est survenue'],
            '503' => [503, 'Maintenance en cours'],
            '504 (modèle 5xx)' => [504, 'Une erreur est survenue'],
        ];
    }

    #[DataProvider('statusCodes')]
    public function test_every_status_code_has_a_french_page_in_the_app_layout(int $status, string $title): void
    {
        Route::get('/_test/erreur/{code}', fn (int $code) => abort($code));

        $this->get('/_test/erreur/'.$status)
            ->assertStatus($status)
            ->assertSee('<html lang="fr"', false)
            ->assertSee($title)
            ->assertSee('rounded-sheet', false)
            ->assertSee('<a href=', false)
            ->assertSee('data-standalone-theme-picker', false)
            ->assertSee('aria-label="Thème de l’interface"', false)
            ->assertDontSee('style=', false)
            ->assertDontSee('Oops')
            ->assertDontSee('An Error Occurred')
            ->assertDontSee('Symfony');
    }

    public function test_a_wrong_http_method_shows_the_french_405_page(): void
    {
        $this->post('/connexion')
            ->assertStatus(405)
            ->assertSee('Action non autorisée')
            ->assertSee('rounded-sheet', false)
            ->assertDontSee('An Error Occurred');

        $this->get('/deconnexion')
            ->assertStatus(405)
            ->assertSee('Action non autorisée');
    }

    public function test_a_post_that_exceeds_the_limit_shows_the_french_413_page(): void
    {
        config(['documents.max_size_kb' => 10240]);
        Route::get('/_test/trop-gros', fn () => throw new PostTooLargeException);

        $this->get('/_test/trop-gros')
            ->assertStatus(413)
            ->assertSee('Envoi trop volumineux')
            ->assertSee('10 Mo');
    }

    public function test_a_missing_csrf_token_shows_the_french_419_page(): void
    {
        // Laravel désactive la vérification CSRF en test : on la fait tourner comme en production.
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });

        $this->actingAs(User::factory()->create())
            ->post('/deconnexion')
            ->assertStatus(419)
            ->assertSee('Session expirée');
    }

    public function test_the_401_page_offers_the_login_page(): void
    {
        Route::get('/_test/non-connecte', fn () => abort(401));

        $this->get('/_test/non-connecte')->assertStatus(401)->assertSee(url('/connexion'), false);
    }

    public function test_error_pages_are_not_used_for_json_requests(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson('/page-qui-n-existe-pas')
            ->assertNotFound()
            ->assertDontSee('<html', false);
    }
}
