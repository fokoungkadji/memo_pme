<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveAccountMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_user_can_reach_protected_pages(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_a_user_deactivated_during_a_session_is_logged_out(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $user->forceFill(['is_active' => false])->save();

        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_the_deactivated_user_sees_a_clear_message_on_the_login_page(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();

        $this->followingRedirects()
            ->get(route('dashboard'))
            ->assertSee('Votre compte est désactivé');
    }
}
