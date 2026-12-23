<?php

namespace Tests\Feature\Api;

use App\Enums\ApiAbility;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    #[DataProvider('apiRoutes')]
    public function test_every_route_refuses_a_request_without_token(string $method, string $uri, ?ApiAbility $ability): void
    {
        $this->json($method, $uri)
            ->assertUnauthorized()
            ->assertExactJson([
                'message' => 'Jeton d’accès absent, invalide, expiré ou révoqué.',
                'code' => 'unauthenticated',
            ]);
    }

    #[DataProvider('apiRoutes')]
    public function test_every_route_refuses_the_session_cookie_of_the_site(string $method, string $uri, ?ApiAbility $ability): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->json($method, $uri)
            ->assertUnauthorized();
    }

    #[DataProvider('apiRoutes')]
    public function test_every_route_refuses_a_revoked_token(string $method, string $uri, ?ApiAbility $ability): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->tokens()->delete();

        $this->withToken($token)
            ->json($method, $uri)
            ->assertUnauthorized();
    }

    #[DataProvider('apiRoutes')]
    public function test_every_route_refuses_an_expired_token(string $method, string $uri, ?ApiAbility $ability): void
    {
        $token = $this->tokenFor(User::factory()->create(), expiresAt: now()->subMinute());

        $this->withToken($token)
            ->json($method, $uri)
            ->assertUnauthorized();
    }

    public function test_an_unknown_token_is_refused(): void
    {
        User::factory()->create();

        $this->withToken('1|faux-jeton')
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_the_answer_is_json_even_without_an_accept_header(): void
    {
        $this->get('/api/v1/me')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonPath('code', 'unauthenticated');
    }

    public function test_a_valid_token_is_accepted_and_its_last_use_is_recorded(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();

        $this->assertNotNull(PersonalAccessToken::query()->sole()->last_used_at);
    }

    public function test_a_token_that_expires_later_is_still_accepted(): void
    {
        $token = $this->tokenFor(User::factory()->create(), expiresAt: now()->addDay());

        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
    }

    public function test_a_deactivated_account_cannot_use_the_api(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        // Désactivation directe en base (le service de l'espace admin supprime aussi les jetons).
        $user->forceFill(['is_active' => false])->save();

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'Ce compte est désactivé.',
                'code' => 'account_inactive',
            ]);
    }

    public function test_an_account_with_an_unverified_email_cannot_use_the_api(): void
    {
        $user = User::factory()->unverified()->create();
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'Validez votre adresse email avant d’utiliser l’API.',
                'code' => 'email_not_verified',
            ]);
    }

    public function test_tokens_expired_for_more_than_a_week_are_pruned_every_day(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'sanctum:prune-expired'));

        $this->assertNotNull($event, 'La commande n’est pas planifiée.');
        $this->assertStringContainsString('--hours=168', (string) $event->command);
        $this->assertSame('0 0 * * *', $event->expression);
    }

    public function test_the_token_of_a_deleted_account_no_longer_works(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user);
        $user->delete();

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }
}
