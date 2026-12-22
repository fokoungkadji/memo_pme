<?php

namespace Tests\Feature\Auth;

use App\Enums\ActivityAction;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\VerifyEmail;
use App\Models\ActivityLog;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Support\VerificationLinkToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Mot-de-passe-solide42';

    public function test_registration_sends_the_verification_email(): void
    {
        Notification::fake();

        Livewire::test(Register::class)
            ->set('name', 'Awa Ndiaye')
            ->set('email', 'awa@example.com')
            ->set('password', self::STRONG_PASSWORD)
            ->set('password_confirmation', self::STRONG_PASSWORD)
            ->call('register')
            ->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'awa@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }

    public function test_an_unverified_user_cannot_reach_the_dashboard(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_a_verified_user_reaches_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_an_unverified_user_can_still_use_the_profile_and_log_out(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get(route('profile'))->assertOk();
        $this->actingAs($user)->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_the_notice_page_invites_the_user_to_check_the_mailbox(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'awa@example.com']);

        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Vérifiez votre boîte mail')
            ->assertSee('awa@example.com')
            ->assertSee('Renvoyer');
    }

    public function test_the_notice_page_is_not_for_guests(): void
    {
        $this->get(route('verification.notice'))->assertRedirect(route('login'));
    }

    public function test_a_verified_user_is_sent_away_from_the_notice_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('verification.notice'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_a_valid_link_verifies_the_email_and_logs_it(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get($this->verificationUrl($user))
            ->assertRedirect(route('dashboard'));

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $log = ActivityLog::where('action', ActivityAction::EmailVerified)->sole();
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_a_new_email_makes_the_previous_link_useless(): void
    {
        $user = User::factory()->unverified()->create();
        $firstLink = $this->extractLinkFromNotification($user);
        $secondLink = $this->extractLinkFromNotification($user);

        $this->actingAs($user)->get($firstLink)->assertRedirect(route('verification.notice'));
        $this->assertFalse($user->refresh()->hasVerifiedEmail());

        $this->actingAs($user)->get($secondLink)->assertRedirect(route('dashboard'));
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_opening_the_link_again_after_success_is_harmless(): void
    {
        $user = User::factory()->unverified()->create();
        $link = $this->extractLinkFromNotification($user);

        $this->actingAs($user)->get($link)->assertRedirect(route('dashboard'));
        $this->actingAs($user->refresh())->get($link)->assertRedirect(route('dashboard'));
    }

    public function test_a_link_without_a_sending_token_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get($this->verificationUrl($user, withToken: false))
            ->assertRedirect(route('verification.notice'));

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_a_link_with_a_wrong_sending_token_is_refused(): void
    {
        $user = User::factory()->unverified()->create();
        app(VerificationLinkToken::class)->issue($user);

        $this->actingAs($user)
            ->get($this->verificationUrl($user, token: 'jeton-invente'))
            ->assertRedirect(route('verification.notice'));

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_a_link_cannot_be_used_twice_after_a_success(): void
    {
        $user = User::factory()->unverified()->create();
        $link = $this->extractLinkFromNotification($user);

        $this->actingAs($user)->get($link)->assertRedirect(route('dashboard'));

        $this->assertNull(app(VerificationLinkToken::class)->current($user));
    }

    public function test_a_new_email_for_another_account_does_not_replace_my_link(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $link = $this->extractLinkFromNotification($user);
        $this->extractLinkFromNotification($other);

        $this->actingAs($user)->get($link)->assertRedirect(route('dashboard'));
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_a_verified_user_can_then_reach_the_dashboard(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get($this->verificationUrl($user));

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_a_link_with_a_wrong_hash_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get($this->verificationUrl($user, hash: sha1('autre@example.com')))
            ->assertRedirect(route('verification.notice'));

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_an_expired_link_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get($this->verificationUrl($user, expiresAt: now()->subMinute()))
            ->assertRedirect(route('verification.notice'));

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_an_unsigned_link_is_refused(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))
            ->assertRedirect(route('verification.notice'));

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_a_link_for_another_account_is_refused(): void
    {
        $victim = User::factory()->unverified()->create();
        $attacker = User::factory()->unverified()->create();

        $this->actingAs($attacker)
            ->get($this->verificationUrl($victim))
            ->assertRedirect(route('verification.notice'));

        $this->assertFalse($victim->refresh()->hasVerifiedEmail());
        $this->assertFalse($attacker->refresh()->hasVerifiedEmail());
    }

    public function test_a_refused_link_shows_why_and_offers_a_new_email(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->followingRedirects()
            ->get($this->verificationUrl($user, expiresAt: now()->subMinute()))
            ->assertOk()
            ->assertSee('Ce lien de validation n’est plus valable')
            ->assertSee('Renvoyer l’email de validation');

        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertDontSee('Ce lien de validation n’est plus valable');
    }

    public function test_the_refused_link_message_is_replaced_once_a_new_email_is_sent(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        session()->flash('verification_link_refused', true);

        Livewire::actingAs($user)
            ->test(VerifyEmail::class)
            ->assertSee('Ce lien de validation n’est plus valable')
            ->call('resend')
            ->assertDontSee('Ce lien de validation n’est plus valable')
            ->assertSee('Un nouvel email de validation vient de vous être envoyé.');
    }

    public function test_a_guest_opening_the_link_is_asked_to_log_in(): void
    {
        $user = User::factory()->unverified()->create();

        $this->get($this->verificationUrl($user))->assertRedirect(route('login'));

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_a_link_sent_to_the_old_email_stops_working_after_an_email_change(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'ancien@example.com']);
        $oldLink = $this->verificationUrl($user);

        $user->update(['email' => 'nouveau@example.com']);

        $this->actingAs($user)->get($oldLink)->assertRedirect(route('verification.notice'));
        $this->assertFalse($user->refresh()->hasVerifiedEmail());
    }

    public function test_the_verification_link_is_rate_limited(): void
    {
        $user = User::factory()->unverified()->create();
        $badLink = $this->verificationUrl($user, hash: 'invalide');

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $this->actingAs($user)->get($badLink)->assertRedirect(route('verification.notice'));
        }

        $this->actingAs($user)->get($badLink)->assertTooManyRequests();
    }

    public function test_the_email_can_be_sent_again(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        Livewire::actingAs($user)
            ->test(VerifyEmail::class)
            ->call('resend')
            ->assertHasNoErrors()
            ->assertSee('Un nouvel email de validation vient de vous être envoyé.');

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }

    public function test_sending_again_is_rate_limited(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $component = Livewire::actingAs($user)->test(VerifyEmail::class);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $component->call('resend')->assertHasNoErrors();
        }

        $component->call('resend')->assertHasErrors(['resend']);

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 3);
    }

    public function test_sending_again_does_nothing_once_the_email_is_verified_elsewhere(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $component = Livewire::actingAs($user)->test(VerifyEmail::class);

        $user->markEmailAsVerified();

        $component->call('resend')->assertRedirect(route('dashboard'));
        Notification::assertNothingSent();
    }

    /**
     * Construit un lien signé comme le fait l'email ; `$withToken = false` simule un lien
     * sans jeton d'envoi, `$token` en impose un autre.
     */
    private function verificationUrl(
        User $user,
        ?string $hash = null,
        $expiresAt = null,
        bool $withToken = true,
        ?string $token = null,
    ): string {
        $parameters = ['id' => $user->id, 'hash' => $hash ?? sha1($user->email)];

        if ($withToken) {
            $parameters[VerificationLinkToken::QUERY_KEY] = $token ?? app(VerificationLinkToken::class)->issue($user);
        }

        return URL::temporarySignedRoute(
            'verification.verify',
            $expiresAt ?? now()->addMinutes(60),
            $parameters,
        );
    }

    /**
     * Construit le message de validation (sans l'envoyer) et rend le lien de son bouton.
     */
    private function extractLinkFromNotification(User $user): string
    {
        $mail = (new VerifyEmailNotification)->toMail($user);

        return $mail->actionUrl;
    }
}
