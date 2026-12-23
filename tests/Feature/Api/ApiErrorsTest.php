<?php

namespace Tests\Feature\Api;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiErrorsTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    public function test_an_exception_that_carries_its_own_response_keeps_it(): void
    {
        // Levée par un middleware : la route elle-même (Route::run) l'attraperait avant le gestionnaire.
        $this->app->instance('test.reponse-prevue', new class
        {
            public function handle(): never
            {
                throw new HttpResponseException(response()->json(['message' => 'Réponse prévue.', 'code' => 'prevue'], 409));
            }
        });
        Route::middleware(['api', 'test.reponse-prevue'])->get('/api/v1/test-reponse', fn () => 'jamais atteint');

        $this->getJson('/api/v1/test-reponse')
            ->assertStatus(409)
            ->assertExactJson(['message' => 'Réponse prévue.', 'code' => 'prevue']);
    }

    public function test_an_unexpected_error_reveals_no_technical_detail_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        Route::middleware('api')->get('/api/v1/test-panne', fn () => throw new RuntimeException('SQLSTATE secret /var/www/chemin'));

        $response = $this->getJson('/api/v1/test-panne');

        $response->assertStatus(500)->assertExactJson([
            'message' => 'Une erreur interne est survenue. Réessayez plus tard.',
            'code' => 'server_error',
        ]);
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent() ?: '');
    }

    public function test_a_missing_document_does_not_reveal_the_model_class_even_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        $user = User::factory()->create();

        $response = $this->withToken($this->tokenFor($user))->getJson('/api/v1/documents/999');

        $response->assertNotFound()->assertExactJson([
            'message' => 'Ressource introuvable.',
            'code' => 'not_found',
        ]);
        $this->assertStringNotContainsString(Document::class, $response->getContent() ?: '');
    }

    public function test_an_unknown_api_address_answers_404_in_json(): void
    {
        $this->getJson('/api/v1/inconnu')
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');
    }

    public function test_a_wrong_method_answers_405_in_json(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->putJson('/api/v1/me')
            ->assertStatus(405)
            ->assertExactJson([
                'message' => 'Méthode HTTP non autorisée pour cette adresse.',
                'code' => 'method_not_allowed',
            ]);
    }

    public function test_the_limit_per_token_answers_429_with_retry_after(): void
    {
        config(['api.requests_per_minute' => 2]);
        $token = $this->tokenFor(User::factory()->create());

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $this->withToken($token)->getJson('/api/v1/me')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'too_many_requests');
    }

    public function test_each_token_has_its_own_limit(): void
    {
        config(['api.requests_per_minute' => 1]);
        $user = User::factory()->create();
        $first = $this->tokenFor($user);
        $second = $this->tokenFor($user);

        $this->withToken($first)->getJson('/api/v1/me')->assertOk();
        $this->withToken($first)->getJson('/api/v1/me')->assertTooManyRequests();

        // Dans un test, le garde garde l'utilisateur de la requête précédente : on l'oublie,
        // comme le ferait une nouvelle requête HTTP.
        $this->app['auth']->forgetGuards();
        $this->withToken($second)->getJson('/api/v1/me')->assertOk();
    }

    public function test_requests_without_valid_token_are_limited_by_ip(): void
    {
        config(['api.requests_per_minute_per_ip' => 2]);

        $this->withToken('1|faux')->getJson('/api/v1/me')->assertUnauthorized();
        $this->withToken('2|faux')->getJson('/api/v1/me')->assertUnauthorized();

        $this->withToken('3|faux')->getJson('/api/v1/me')->assertTooManyRequests();
    }
}
