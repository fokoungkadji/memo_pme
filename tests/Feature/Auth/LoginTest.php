<?php

namespace Tests\Feature\Auth;

use App\Livewire\Auth\Login;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login as LoginEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_displayed_to_guests(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Se connecter');
    }

    public function test_authenticated_users_are_redirected_away_from_login(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_guests_are_redirected_to_login_from_protected_pages(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_a_user_can_log_in_with_valid_credentials(): void
    {
        Event::fake([LoginEvent::class]);
        $user = User::factory()->create(['email' => 'awa@example.com']);

        $this->loginWith('awa@example.com', 'password')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(LoginEvent::class);
    }

    public function test_the_email_is_matched_case_insensitively(): void
    {
        $user = User::factory()->create(['email' => 'awa@example.com']);

        $this->loginWith('  AWA@Example.com ', 'password')->assertHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_fails_with_a_wrong_password(): void
    {
        Event::fake([Failed::class]);
        User::factory()->create(['email' => 'awa@example.com']);

        $this->loginWith('awa@example.com', 'mauvais-mot-de-passe')
            ->assertHasErrors(['email'])
            ->assertSee('Ces identifiants ne correspondent à aucun compte');

        $this->assertGuest();
        Event::assertDispatched(Failed::class);
    }

    public function test_an_unknown_email_gets_the_same_message_as_a_wrong_password(): void
    {
        $this->loginWith('inconnu@example.com', 'password')
            ->assertHasErrors(['email'])
            ->assertSee('Ces identifiants ne correspondent à aucun compte');

        $this->assertGuest();
    }

    public function test_required_fields_are_reported_in_french(): void
    {
        Livewire::test(Login::class)
            ->call('login')
            ->assertHasErrors(['email' => 'required', 'password' => 'required'])
            ->assertSee('Le champ adresse email est obligatoire.');
    }

    public function test_a_deactivated_account_cannot_log_in(): void
    {
        Event::fake([LoginEvent::class]);
        User::factory()->inactive()->create(['email' => 'awa@example.com']);

        $this->loginWith('awa@example.com', 'password')
            ->assertHasErrors(['email'])
            ->assertSee('Votre compte est désactivé');

        $this->assertGuest();
        Event::assertNotDispatched(LoginEvent::class);
    }

    public function test_a_deactivated_account_is_not_revealed_with_a_wrong_password(): void
    {
        User::factory()->inactive()->create(['email' => 'awa@example.com']);

        $this->loginWith('awa@example.com', 'mauvais-mot-de-passe')
            ->assertSee('Ces identifiants ne correspondent à aucun compte')
            ->assertDontSee('désactivé');
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        Event::fake([Lockout::class, LoginEvent::class]);
        User::factory()->create(['email' => 'awa@example.com']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->loginWith('awa@example.com', 'mauvais-mot-de-passe')
                ->assertSee('Ces identifiants ne correspondent à aucun compte');
        }

        $this->loginWith('awa@example.com', 'password')
            ->assertHasErrors(['email'])
            ->assertSee('Trop de tentatives de connexion');

        $this->assertGuest();
        Event::assertDispatched(Lockout::class);
        Event::assertNotDispatched(LoginEvent::class);
    }

    public function test_login_is_rate_limited_per_ip_whatever_the_email(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->loginWith("inconnu{$attempt}@example.com", 'mauvais-mot-de-passe')
                ->assertSee('Ces identifiants ne correspondent à aucun compte');
        }

        $this->loginWith('awa@example.com', 'password')
            ->assertHasErrors(['email'])
            ->assertSee('Trop de tentatives de connexion');

        $this->assertGuest();
    }

    public function test_a_successful_login_does_not_reset_the_ip_counter(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        for ($attempt = 1; $attempt <= 19; $attempt++) {
            $this->loginWith("inconnu{$attempt}@example.com", 'mauvais-mot-de-passe');
        }
        $this->loginWith('awa@example.com', 'password')->assertHasNoErrors();
        auth()->logout();

        $this->loginWith('inconnu20@example.com', 'mauvais-mot-de-passe');
        $this->loginWith('awa@example.com', 'password')->assertSee('Trop de tentatives de connexion');
    }

    public function test_attempts_on_a_deactivated_account_count_for_the_ip_limit(): void
    {
        User::factory()->create(['email' => 'awa@example.com', 'is_active' => false]);

        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->loginWith("inconnu{$attempt}@example.com", 'mauvais-mot-de-passe');
        }

        $this->loginWith('awa@example.com', 'password')->assertSee('Trop de tentatives de connexion');
    }

    public function test_the_rate_limit_ignores_email_case(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        foreach (['awa@example.com', 'AWA@example.com', 'Awa@example.com', 'awa@EXAMPLE.com', ' awa@example.com'] as $email) {
            $this->loginWith($email, 'mauvais-mot-de-passe');
        }

        $this->loginWith('awa@example.com', 'password')
            ->assertSee('Trop de tentatives de connexion');
    }

    public function test_a_successful_login_resets_the_attempt_counter(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->loginWith('awa@example.com', 'mauvais-mot-de-passe');
        }
        $this->loginWith('awa@example.com', 'password')->assertHasNoErrors();
        auth()->logout();

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->loginWith('awa@example.com', 'mauvais-mot-de-passe')
                ->assertDontSee('Trop de tentatives');
        }
    }

    public function test_the_password_is_cleared_after_a_validation_failure(): void
    {
        Livewire::test(Login::class)
            ->set('password', 'secret-en-clair')
            ->call('login')
            ->assertHasErrors(['email'])
            ->assertSet('password', '');
    }

    public function test_an_oversized_password_is_rejected_before_hashing(): void
    {
        $this->loginWith('awa@example.com', str_repeat('a', 256))
            ->assertHasErrors(['password' => 'max']);
    }

    public function test_the_session_id_is_regenerated_on_login(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);
        $this->startSession();
        $before = session()->getId();

        $this->loginWith('awa@example.com', 'password');

        $this->assertNotSame($before, session()->getId());
    }

    private function loginWith(string $email, string $password): Testable
    {
        return Livewire::test(Login::class)
            ->set('email', $email)
            ->set('password', $password)
            ->call('login');
    }
}
