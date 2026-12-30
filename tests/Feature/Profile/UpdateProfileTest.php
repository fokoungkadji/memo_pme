<?php

namespace Tests\Feature\Profile;

use App\Enums\ActivityAction;
use App\Enums\VerificationEmailOutcome;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Profile\UpdateProfile;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\VerifyEmailNotification;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class UpdateProfileTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'password';

    private function makeTheMailServerFail(): void
    {
        $this->app->instance(NotificationDispatcher::class, new class implements NotificationDispatcher
        {
            public function send($notifiables, $notification): void
            {
                throw new RuntimeException('SMTP indisponible');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null): void
            {
                throw new RuntimeException('SMTP indisponible');
            }
        });
    }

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
            ->assertSee('Cette adresse est déjà utilisée par un autre compte.');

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

        $this->assertSame(['name', 'email', 'current_password', 'verificationOutcome', 'verificationRetryAfter', 'saved'], array_keys($component->instance()->all()));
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
        $this->makeTheMailServerFail();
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

    public function test_the_current_password_attribute_is_translated_in_validation_errors(): void
    {
        Livewire::actingAs(User::factory()->create(['email' => 'avant@example.com']))
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->call('save')
            ->assertSee('Le champ mot de passe actuel est obligatoire.')
            ->assertDontSee('current password');
    }

    public function test_the_verification_email_is_sent_and_announced_after_an_email_change(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertSet('verificationRetryAfter', null)
            ->assertSet('verificationOutcome', VerificationEmailOutcome::Sent)
            ->assertSee('un email de validation vient de vous être envoyé')
            ->assertDontSee('trop de demandes');

        Notification::assertSentTo($user->refresh(), VerifyEmailNotification::class);
    }

    public function test_a_throttled_verification_email_is_not_announced_as_sent(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'avant@example.com']);
        $key = VerifyEmail::resendLimits($user)[0]['key'];

        for ($hit = 0; $hit < 3; $hit++) {
            RateLimiter::hit($key, 600);
        }

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('l’email de validation n’a pas pu être envoyé')
            ->assertSee('dans 10 minutes')
            ->assertSee('Renvoyer l’email')
            ->assertSet('verificationOutcome', VerificationEmailOutcome::Throttled)
            ->assertDontSee('vient de vous être envoyé');

        $this->assertSame('apres@example.com', $user->refresh()->email);
        Notification::assertNotSentTo($user, VerifyEmailNotification::class);
    }

    public function test_the_previous_address_is_warned_with_the_date_when_the_email_changes(): void
    {
        Notification::fake();
        $this->travelTo(CarbonImmutable::parse('2026-03-14 09:05:00', 'UTC'));
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors();

        Notification::assertSentOnDemandTimes(EmailChangedNotification::class, 1);
        Notification::assertSentOnDemand(
            EmailChangedNotification::class,
            function (EmailChangedNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
                $mail = $notification->toMail($notifiable);
                $text = implode("\n", [...$mail->introLines, ...$mail->outroLines]);

                return $notifiable->routeNotificationFor('mail') === 'avant@example.com'
                    && $mail->subject === 'Votre adresse email a été modifiée — Mémo_PME'
                    && str_contains($text, 'le 14/03/2026 à 10:05')
                    && $mail->actionUrl === null
                    && ! str_contains($text, 'apres@example.com');
            },
        );
    }

    public function test_an_unverified_previous_address_is_not_warned(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'jamais-validee@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors();

        Notification::assertSentOnDemandTimes(EmailChangedNotification::class, 0);
    }

    public function test_the_previous_address_is_not_warned_when_the_change_is_refused(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', 'mauvais-mot-de-passe')
            ->call('save')
            ->assertHasErrors('current_password');

        Notification::assertNothingSent();
    }

    public function test_the_throttled_message_says_one_minute_when_less_than_a_minute_is_left(): void
    {
        $user = User::factory()->create();
        $key = VerifyEmail::resendLimits($user)[0]['key'];

        for ($hit = 0; $hit < 3; $hit++) {
            RateLimiter::hit($key, 20);
        }

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertSee('dans 1 minute.');
    }

    public function test_the_throttled_message_goes_away_on_the_next_save(): void
    {
        $user = User::factory()->create();
        $key = VerifyEmail::resendLimits($user)[0]['key'];

        for ($hit = 0; $hit < 3; $hit++) {
            RateLimiter::hit($key, 600);
        }

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertNotSet('verificationRetryAfter', null)
            ->set('name', 'Autre nom')
            ->call('save')
            ->assertSet('verificationRetryAfter', null)
            ->assertDontSee('trop de demandes');
    }

    public function test_the_verification_retry_delay_cannot_be_set_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs(User::factory()->create())
            ->test(UpdateProfile::class)
            ->set('verificationRetryAfter', 5);
    }

    public function test_the_success_message_is_cleared_by_the_next_action_of_another_form(): void
    {
        $component = Livewire::actingAs(User::factory()->create())->test(UpdateProfile::class);

        $component->set('name', 'Nouveau nom')->call('save')->assertSet('saved', true);

        $component->call('dismissSuccessMessage', 'un-autre-composant')->assertSet('saved', false);
    }

    public function test_the_success_message_is_kept_when_the_action_comes_from_the_same_form(): void
    {
        $component = Livewire::actingAs(User::factory()->create())->test(UpdateProfile::class);

        $component->set('name', 'Nouveau nom')->call('save')->assertSet('saved', true);

        $component->call('dismissSuccessMessage', $component->id())->assertSet('saved', true);
    }

    public function test_each_save_announces_the_start_of_an_action_to_the_other_forms(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UpdateProfile::class)
            ->set('name', '')
            ->call('save')
            ->assertDispatched('profile-action-started');
    }

    public function test_a_failed_save_clears_the_previous_success_message(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UpdateProfile::class)
            ->set('name', 'Nouveau nom')
            ->call('save')
            ->assertSet('saved', true)
            ->set('name', '')
            ->call('save')
            ->assertSet('saved', false);
    }

    public function test_the_header_is_told_the_new_name(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UpdateProfile::class)
            ->set('name', 'Nouveau nom')
            ->call('save')
            ->assertDispatched('profile-name-updated', name: 'Nouveau nom');
    }

    public function test_the_header_is_not_told_anything_when_the_name_is_unchanged(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', $user->name)
            ->call('save')
            ->assertNotDispatched('profile-name-updated');
    }

    public function test_changing_the_name_is_logged_without_any_value(): void
    {
        $user = User::factory()->create(['name' => 'Ancien Nom']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', 'Nouveau Nom')
            ->call('save');

        $this->assertSame([ActivityAction::ProfileUpdated], $user->activityLogs()->pluck('action')->all());
        $this->assertSame(['id', 'user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'channel', 'ip_address', 'created_at'], array_keys($user->activityLogs()->firstOrFail()->getAttributes()));
    }

    public function test_changing_the_email_is_logged_as_a_fact_only(): void
    {
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save');

        $this->assertSame([ActivityAction::EmailChanged], $user->activityLogs()->pluck('action')->all());
        $this->assertDatabaseMissing('activity_logs', ['action' => 'profile.updated']);
        $this->assertStringNotContainsString('example.com', json_encode($user->activityLogs()->get()->toArray()));
    }

    public function test_changing_name_and_email_together_writes_two_log_lines(): void
    {
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', 'Nouveau Nom')
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save');

        $this->assertEqualsCanonicalizing(
            [ActivityAction::ProfileUpdated, ActivityAction::EmailChanged],
            $user->activityLogs()->pluck('action')->all(),
        );
    }

    public function test_saving_without_any_change_writes_no_log_line(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(0, $user->activityLogs()->count());
    }

    public function test_a_rejected_change_writes_no_log_line(): void
    {
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('name', 'Nouveau Nom')
            ->set('email', 'apres@example.com')
            ->set('current_password', 'Mauvais-mot-de-passe1')
            ->call('save');

        $this->assertSame(0, $user->activityLogs()->count());
    }

    public function test_a_plain_page_load_of_an_unverified_account_does_not_claim_an_email_was_sent(): void
    {
        Livewire::actingAs(User::factory()->unverified()->create())
            ->test(UpdateProfile::class)
            ->assertSet('verificationOutcome', null)
            ->assertSee('Votre adresse email n’est pas encore validée.')
            ->assertSee('Renvoyer l’email')
            ->assertDontSee('envoyé');
    }

    public function test_a_verified_account_sees_no_verification_banner(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UpdateProfile::class)
            ->assertDontSee('pas encore validée');
    }

    public function test_a_failed_verification_email_is_reported_honestly_without_technical_detail(): void
    {
        $this->makeTheMailServerFail();
        $user = User::factory()->create(['email' => 'avant@example.com']);

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('verificationOutcome', VerificationEmailOutcome::Failed)
            ->assertSee('l’email de validation n’a pas pu être envoyé pour le moment')
            ->assertSee('Renvoyer l’email')
            ->assertDontSee('SMTP')
            ->assertDontSee('RuntimeException')
            ->assertDontSee('vient de vous être envoyé');

        $this->assertSame('apres@example.com', $user->refresh()->email);
    }

    public function test_a_failed_verification_email_is_reported_to_the_laravel_log(): void
    {
        Exceptions::fake();
        $this->makeTheMailServerFail();

        Livewire::actingAs(User::factory()->create())
            ->test(UpdateProfile::class)
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save');

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'SMTP indisponible');
    }

    public function test_the_banner_outcome_is_cleared_when_another_form_acts(): void
    {
        Notification::fake();
        $component = Livewire::actingAs(User::factory()->create())->test(UpdateProfile::class);

        $component
            ->set('email', 'apres@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertSet('verificationOutcome', VerificationEmailOutcome::Sent)
            ->call('dismissSuccessMessage', 'un-autre-composant')
            ->assertSet('verificationOutcome', null)
            ->assertSet('saved', false)
            ->assertDontSee('vient de vous être envoyé')
            ->assertSee('Votre adresse email n’est pas encore validée.');
    }

    public function test_changing_the_email_removes_the_reset_request_of_the_old_address(): void
    {
        $user = User::factory()->create(['email' => 'ancienne@example.com']);
        Password::createToken($user);

        Livewire::actingAs($user)->test(UpdateProfile::class)
            ->set('email', 'nouvelle@example.com')
            ->set('current_password', self::PASSWORD)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'ancienne@example.com']);
    }
}
