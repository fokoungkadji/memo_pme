<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Laravel désactive la vérification CSRF pendant les tests : ces tests la font
 * tourner comme en production pour prouver que le jeton est exigé.
 */
class CsrfProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    public function test_a_logout_request_without_csrf_token_is_refused(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertStatus(419);

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_logout_request_with_the_session_csrf_token_is_accepted(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['_token' => 'jeton-de-test'])
            ->post(route('logout'), ['_token' => 'jeton-de-test'])
            ->assertRedirect();

        $this->assertGuest();
    }

    public function test_a_theme_change_without_csrf_token_is_refused(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('theme.update'), ['theme' => 'dark'])
            ->assertStatus(419);

        $this->assertSame('system', $user->refresh()->theme->value);
    }

    public function test_a_livewire_update_without_csrf_token_is_refused(): void
    {
        $this->postJson(app('livewire')->getUpdateUri(), ['components' => []], ['X-Livewire' => '1'])
            ->assertStatus(419);
    }
}
