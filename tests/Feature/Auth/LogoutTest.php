<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_log_out(): void
    {
        Event::fake([Logout::class]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
        Event::assertDispatched(Logout::class);
    }

    public function test_the_session_is_invalidated_on_logout(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->startSession();
        $before = session()->token();

        $this->post(route('logout'));

        $this->assertNotSame($before, session()->token());
    }

    public function test_a_guest_cannot_use_the_logout_route(): void
    {
        // Un invité qui envoie le formulaire avait une session, expirée depuis : la connexion le dit.
        $this->post(route('logout'))->assertRedirect(route('login', ['session' => 'expiree']));
    }

    public function test_logout_is_not_available_through_a_get_request(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('logout'))
            ->assertStatus(405);
    }

    public function test_the_logout_form_carries_a_csrf_token(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('name="_token"', false)
            ->assertSee(route('logout'), false);
    }

    public function test_the_logout_route_goes_through_the_csrf_protected_web_group(): void
    {
        $this->assertContains('web', app('router')->getRoutes()->getByName('logout')->gatherMiddleware());
    }
}
