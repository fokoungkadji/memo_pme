<?php

namespace Tests\Feature\Api;

use App\Enums\ApiAbility;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApiAbilitiesTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    #[DataProvider('apiRoutes')]
    public function test_a_token_without_the_required_ability_is_refused_with_403(string $method, string $uri, ?ApiAbility $ability): void
    {
        if ($ability === null) {
            $this->expectNotToPerformAssertions();

            return;
        }

        $otherAbilities = array_values(array_filter(ApiAbility::cases(), fn (ApiAbility $other): bool => $other !== $ability));
        $token = $this->tokenFor(User::factory()->create(), $otherAbilities);

        $this->withToken($token)
            ->json($method, $uri)
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'Ce jeton n’a pas le droit nécessaire : '.$ability->value.'.',
                'code' => 'missing_ability',
            ]);
    }

    public function test_the_read_ability_does_not_allow_deleting(): void
    {
        $user = User::factory()->create();
        $token = $this->tokenFor($user, [ApiAbility::DocumentsRead]);

        $this->withToken($token)->getJson('/api/v1/documents')->assertOk();
        $this->withToken($token)->deleteJson('/api/v1/documents/1')->assertForbidden();
    }
}
