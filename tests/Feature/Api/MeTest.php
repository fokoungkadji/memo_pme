<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    public function test_it_returns_the_name_email_and_credit_balance_of_the_token_owner(): void
    {
        $user = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.test']);
        $user->forceFill(['free_requests_left' => 3, 'credits_balance' => 40])->save();

        $this->withToken($this->tokenFor($user, []))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.name', 'Alice Martin')
            ->assertJsonPath('data.email', 'alice@example.test')
            ->assertJsonPath('data.credits.free_requests', 3)
            ->assertJsonPath('data.credits.subscription_requests', 0)
            ->assertJsonPath('data.credits.purchased', 40)
            ->assertJsonPath('data.credits.total', 43)
            ->assertJsonPath('data.credits.subscription_ends_at', null);
    }

    public function test_it_needs_no_particular_ability(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user, []))
            ->getJson('/api/v1/me')
            ->assertOk();
    }

    public function test_it_exposes_no_sensitive_field(): void
    {
        $user = User::factory()->admin()->create();

        $data = $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/me')
            ->json('data');

        $this->assertSame(['id', 'name', 'email', 'email_verified_at', 'created_at', 'credits'], array_keys($data));
    }
}
