<?php

namespace Tests\Feature\Api;

use App\Enums\ApiAbility;
use App\Models\AiRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AiHistoryTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    public function test_the_history_is_empty_while_no_ai_request_was_made(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user, [ApiAbility::AiRead]))
            ->getJson('/api/v1/ai/history')
            ->assertOk()
            ->assertExactJson([
                'data' => [],
                'links' => [
                    'first' => url('/api/v1/ai/history?page=1'),
                    'last' => url('/api/v1/ai/history?page=1'),
                    'prev' => null,
                    'next' => null,
                ],
                'meta' => [
                    'current_page' => 1,
                    'from' => null,
                    'last_page' => 1,
                    'path' => url('/api/v1/ai/history'),
                    'per_page' => 15,
                    'to' => null,
                    'total' => 0,
                ],
            ]);
    }

    public function test_it_lists_only_the_requests_of_the_token_owner_most_recent_first(): void
    {
        $user = User::factory()->create();
        $older = AiRequest::factory()->for($user)->create(['created_at' => now()->subDay()]);
        $newer = AiRequest::factory()->for($user)->create(['estimated_cost' => '0.012345', 'model' => 'llama3.2']);
        AiRequest::factory()->create();

        $response = $this->withToken($this->tokenFor($user, [ApiAbility::AiRead]))
            ->getJson('/api/v1/ai/history')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.model', 'llama3.2')
            ->assertJsonPath('data.0.estimated_cost', '0.012345')
            ->assertJsonPath('data.1.id', $older->id);

        $this->assertSame(
            ['id', 'model', 'input_tokens', 'output_tokens', 'estimated_cost', 'currency', 'created_at'],
            array_keys($response->json('data.0')),
        );
    }

    public function test_the_tokens_and_the_cost_are_null_when_they_are_not_known(): void
    {
        $user = User::factory()->create();
        $request = AiRequest::factory()->for($user)->create();
        DB::table('ai_requests')->where('id', $request->id)->update(['input_tokens' => null, 'output_tokens' => null, 'estimated_cost' => null]);

        $this->withToken($this->tokenFor($user, [ApiAbility::AiRead]))
            ->getJson('/api/v1/ai/history')
            ->assertOk()
            ->assertJsonPath('data.0.input_tokens', null)
            ->assertJsonPath('data.0.output_tokens', null)
            ->assertJsonPath('data.0.estimated_cost', null);
    }

    public function test_per_page_is_capped(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user, [ApiAbility::AiRead]))
            ->getJson('/api/v1/ai/history?per_page=101')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonStructure(['errors' => ['per_page']]);
    }
}
