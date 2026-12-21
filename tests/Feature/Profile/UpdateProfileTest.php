<?php

namespace Tests\Feature\Profile;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Livewire\Profile\UpdateProfile;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password';

    public function test_form_is_prefilled_with_the_current_values(): void
    {
        $user = User::factory()->create(['name' => 'Awa Diop', 'email' => 'awa@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->assertSet('name', 'Awa Diop')
            ->assertSet('email', 'awa@example.com');
    }

    public function test_a_user_can_update_name_and_email(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', '  Nouveau Nom ')
            ->set('email', ' Nouveau@Example.COM ')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Vos informations ont été enregistrées.');

        $user->refresh();
        $this->assertSame('Nouveau Nom', $user->name);
        $this->assertSame('nouveau@example.com', $user->email);
    }

    public function test_changing_the_email_resets_its_verification(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'autre@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save');

        $this->assertNull($user->refresh()->email_verified_at);
    }

    public function test_keeping_the_same_email_keeps_its_verification(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', 'Autre nom')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_email_already_taken_is_rejected(): void
    {
        User::factory()->create(['email' => 'pris@example.com']);
        $user = User::factory()->create();
        $originalEmail = $user->email;

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'PRIS@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasErrors(['email'])
            ->assertSee('Cette adresse email est déjà utilisée.');

        $this->assertSame($originalEmail, $user->refresh()->email);
    }

    public function test_invalid_values_are_rejected(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UpdateProfile::class)
            ->set('name', '')
            ->set('email', 'pas-un-email')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'email' => 'email']);
    }

    public function test_a_user_can_only_change_their_own_profile(): void
    {
        $victim = User::factory()->create(['name' => 'Victime', 'email' => 'victime@example.com']);
        $attacker = User::factory()->create();

        Livewire::actingAs($attacker)
            ->test(UpdateProfile::class)
            ->set('name', 'Pirate')
            ->set('email', 'pirate@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save');

        $this->assertSame('Victime', $victim->refresh()->name);
        $this->assertSame('victime@example.com', $victim->email);
        $this->assertSame('Pirate', $attacker->refresh()->name);
    }

    public function test_the_component_exposes_no_user_identifier(): void
    {
        $component = Livewire::actingAs(User::factory()->create())->test(UpdateProfile::class);

        $this->assertSame(['name', 'email', 'current_password', 'saved'], array_keys($component->instance()->all()));
    }

    public function test_name_only_edits_are_not_rate_limited(): void
    {
        $component = Livewire::actingAs(User::factory()->create())->test(UpdateProfile::class);

        for ($attempt = 1; $attempt <= 15; $attempt++) {
            $component->set('name', 'Nom '.$attempt)->call('save')->assertHasNoErrors();
        }
    }

    public function test_wrong_passwords_for_an_email_change_are_rate_limited(): void
    {
        $user = User::factory()->create(['email' => 'avant@example.com']);
        $component = Livewire::actingAs($user)->test(UpdateProfile::class);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $component
                ->set('email', 'apres@example.com')
                ->set('current_password', 'Mauvais-mot-de-passe1')
                ->call('save');
        }

        $component
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasErrors(['current_password'])
            ->assertSee('Trop de tentatives');

        $this->assertSame('avant@example.com', $user->refresh()->email);
    }

    public function test_an_email_stored_with_uppercase_letters_is_not_treated_as_a_change(): void
    {
        $user = User::factory()->create(['email' => 'Jean@Exemple.fr']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', 'Jean Dupont')
            ->call('save')
            ->assertHasNoErrors();

        $user->refresh();
        $this->assertSame('Jean Dupont', $user->name);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_changing_the_email_requires_the_current_password(): void
    {
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->call('save')
            ->assertHasErrors(['current_password' => 'required']);

        $this->assertSame('avant@example.com', $user->refresh()->email);
    }

    public function test_changing_the_email_with_a_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', 'Mauvais-mot-de-passe1')
            ->call('save')
            ->assertHasErrors(['current_password'])
            ->assertSee('Le mot de passe saisi est incorrect.')
            ->assertSet('current_password', '');

        $this->assertSame('avant@example.com', $user->refresh()->email);
    }

    public function test_changing_only_the_name_does_not_require_the_password(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', 'Autre nom')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Autre nom', $user->refresh()->name);
    }

    public function test_other_sessions_are_logged_out_when_the_email_changes(): void
    {
        $user = User::factory()->create();
        $oldHash = $user->password;

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors();

        $this->flushSession();
        auth()->forgetGuards();

        $this->actingAs($user->refresh())
            ->withSession(['password_hash_web' => $oldHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_the_current_session_stays_valid_when_the_email_changes(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save');

        $this->assertSame(
            Auth::guard('web')->hashPasswordForCookie($user->refresh()->password),
            session('password_hash_web'),
        );
    }

    public function test_account_and_session_middleware_apply_to_livewire_updates(): void
    {
        $persistentMiddleware = Livewire::getPersistentMiddleware();

        $this->assertContains(EnsureAccountIsActive::class, $persistentMiddleware);
        $this->assertContains(AuthenticateSession::class, $persistentMiddleware);
    }

    public function test_changing_the_email_sends_a_verification_email_to_the_new_address(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Votre adresse email n’est pas encore validée');

        Notification::assertSentToTimes($user->refresh(), VerifyEmailNotification::class, 1);
        $this->assertSame('apres@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_the_new_email_must_be_validated_before_reaching_the_app_again(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save');

        $this->actingAs($user->refresh())
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_changing_only_the_name_does_not_send_a_verification_email(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', 'Nouveau Nom')
            ->call('save')
            ->assertHasNoErrors();

        Notification::assertNothingSent();
        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_a_failing_mail_server_does_not_cancel_the_email_change(): void
    {
        $this->app->instance(NotificationDispatcher::class, new class implements NotificationDispatcher
        {
            public function send($notifiables, $notification): void
            {
                throw new \RuntimeException('SMTP indisponible');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null): void
            {
                throw new \RuntimeException('SMTP indisponible');
            }
        });
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('apres@example.com', $user->refresh()->email);
    }

    public function test_repeated_email_changes_cannot_flood_third_parties_with_verification_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'depart@example.com']);
        $component = Livewire::actingAs($user)->test(UpdateProfile::class);

        foreach (['a@example.com', 'b@example.com', 'c@example.com', 'd@example.com', 'e@example.com'] as $email) {
            $component
                ->set('email', $email)
                ->set('current_password', self::PASSWORD)
                ->call('save')
                ->assertHasNoErrors();
        }

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 3);
        $this->assertSame('e@example.com', $user->refresh()->email);
    }
}
