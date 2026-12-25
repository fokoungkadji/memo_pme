<?php

namespace Tests\Feature\Assistant;

use App\Http\Controllers\StopAnswerController;
use App\Models\User;
use App\Support\ChatStopSignal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La route du bouton « Arrêter » (tâche 21.2) : elle pose un drapeau propre au compte connecté.
 */
class StopAnswerRouteTest extends TestCase
{
    use RefreshDatabase;

    private const string TOKEN = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    public function test_a_verified_account_posts_its_token_and_the_stop_is_recorded(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('assistant.stop'), ['token' => self::TOKEN])
            ->assertNoContent();

        $this->assertTrue((new ChatStopSignal)->isRequested($user, self::TOKEN));
    }

    public function test_the_token_of_another_account_stops_nothing(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();

        $this->actingAs($attacker)
            ->postJson(route('assistant.stop'), ['token' => self::TOKEN])
            ->assertNoContent();

        $this->assertFalse((new ChatStopSignal)->isRequested($victim, self::TOKEN));
    }

    public function test_a_guest_is_refused(): void
    {
        $this->postJson(route('assistant.stop'), ['token' => self::TOKEN])->assertUnauthorized();
    }

    public function test_an_unverified_account_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->postJson(route('assistant.stop'), ['token' => self::TOKEN])
            ->assertForbidden();

        $this->assertFalse((new ChatStopSignal)->isRequested($user, self::TOKEN));
    }

    public function test_a_deactivated_account_is_refused(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)
            ->postJson(route('assistant.stop'), ['token' => self::TOKEN])
            ->assertRedirect();

        $this->assertFalse((new ChatStopSignal)->isRequested($user, self::TOKEN));
    }

    public function test_an_invalid_or_missing_token_is_refused(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('assistant.stop'), [])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->actingAs($user)->postJson(route('assistant.stop'), ['token' => 'court'])->assertUnprocessable();
        $this->actingAs($user)->postJson(route('assistant.stop'), ['token' => ['a1b2c3d4e5f6a7b8c9d0e1f2']])->assertUnprocessable();
    }

    public function test_the_route_only_answers_to_post(): void
    {
        $this->actingAs(User::factory()->create())
            ->getJson(route('assistant.stop'))
            ->assertStatus(405);
    }

    public function test_the_number_of_stops_per_minute_is_limited(): void
    {
        $this->actingAs(User::factory()->create());

        for ($request = 0; $request < StopAnswerController::REQUESTS_PER_MINUTE; $request++) {
            $this->postJson(route('assistant.stop'), ['token' => self::TOKEN])->assertNoContent();
        }

        $this->postJson(route('assistant.stop'), ['token' => self::TOKEN])->assertTooManyRequests();
    }
}
