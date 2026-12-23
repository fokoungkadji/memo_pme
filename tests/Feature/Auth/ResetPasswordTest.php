<?php

namespace Tests\Feature\Auth;

use App\Enums\ActivityAction;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\ResetPassword;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResetPasswordTest extends TestCase
{
    use PasswordLengthCases;
    use RefreshDatabase;

    private const OLD_PASSWORD = 'Ancien-mot-de-passe42';

    private const NEW_PASSWORD = 'Nouveau-mot-de-passe77';

    public function test_the_page_is_displayed_and_never_leaks_the_token_through_the_referrer(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Choisir un nouveau mot de passe')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }

    public function test_the_email_is_prefilled_from_the_link(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertSee($user->email);
    }

    public function test_an_expired_link_is_announced_as_soon_as_the_page_opens(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);
        $this->travel(61)->minutes();

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Ce lien de réinitialisation n’est pas valide ou a expiré.')
            ->assertSee('Demander un nouveau lien')
            ->assertSee(route('password.request'), escape: false)
            ->assertDontSee('Réinitialiser le mot de passe');
    }

    public function test_a_wrong_token_and_an_unknown_email_give_the_same_page_on_opening(): void
    {
        $user = $this->userWithOldPassword();
        Password::createToken($user);

        foreach ([['jeton-invalide', $user->email], ['jeton-invalide', 'inconnu@example.com'], ['jeton-invalide', '']] as [$token, $email]) {
            $this->get(route('password.reset', ['token' => $token, 'email' => $email]))
                ->assertOk()
                ->assertSee('Ce lien de réinitialisation n’est pas valide ou a expiré.')
                ->assertDontSee('Réinitialiser le mot de passe');
        }
    }

    public function test_opening_invalid_links_counts_toward_the_failure_limit(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->get(route('password.reset', ['token' => 'jeton-invalide-'.$attempt, 'email' => $user->email]))->assertOk();
        }

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->assertOk()
            ->assertSee('Trop de demandes')
            ->assertDontSee('Réinitialiser le mot de passe');
    }

    public function test_authenticated_users_are_redirected_away(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('password.reset', ['token' => 'abc']))
            ->assertRedirect(route('dashboard'));
    }

    public function test_the_password_can_be_reset_and_the_old_one_stops_working(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);
        $oldRememberToken = $user->remember_token;

        $this->submit($token, $user->email)
            ->assertHasNoErrors()
            ->assertRedirect(route('login'));

        $user->refresh();
        $this->assertFalse(Hash::check(self::OLD_PASSWORD, $user->password));
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->password));
        $this->assertNotSame($oldRememberToken, $user->remember_token);
        $this->assertGuest();
    }

    public function test_the_user_can_log_in_with_the_new_password(): void
    {
        $user = $this->userWithOldPassword();

        $this->submit(Password::createToken($user), $user->email);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', self::NEW_PASSWORD)
            ->call('login')
            ->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_login_page_confirms_the_reset(): void
    {
        $user = $this->userWithOldPassword();

        $this->submit(Password::createToken($user), $user->email);

        $this->get(route('login'))->assertSee('Votre mot de passe a été réinitialisé.');
    }

    public function test_a_link_can_only_be_used_once(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);

        $this->submit($token, $user->email)->assertHasNoErrors();
        $this->submit($token, $user->email, 'Encore-un-autre-mdp99')->assertHasErrors(['email']);

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->refresh()->password));
    }

    public function test_an_expired_link_is_refused(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);

        $this->travel(61)->minutes();

        $this->submit($token, $user->email)->assertHasErrors(['email']);
        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_an_invalid_token_is_refused(): void
    {
        $user = $this->userWithOldPassword();
        Password::createToken($user);

        $this->submit('jeton-invalide', $user->email)
            ->assertHasErrors(['email'])
            ->assertSee('Ce lien de réinitialisation n’est pas valide ou a expiré.');
        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_a_token_used_with_another_email_is_refused_with_the_same_message(): void
    {
        $user = $this->userWithOldPassword();
        User::factory()->create(['email' => 'autre@example.com']);
        $token = Password::createToken($user);

        $this->submit($token, 'autre@example.com')
            ->assertSee('Ce lien de réinitialisation n’est pas valide ou a expiré.');
        $this->submit($token, 'inconnu@example.com')
            ->assertSee('Ce lien de réinitialisation n’est pas valide ou a expiré.');
    }

    public function test_the_new_password_must_follow_the_registration_rules(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);

        foreach (['Court1a', 'toutenminuscule123', 'TOUTENMAJUSCULE123', 'SansChiffreDuTout'] as $weak) {
            $this->submit($token, $user->email, $weak)->assertHasErrors(['password']);
        }

        $this->submit($token, $user->email, self::NEW_PASSWORD, 'Different-mdp-77')
            ->assertHasErrors(['password' => 'confirmed']);
        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    #[DataProvider('passwordLengths')]
    public function test_the_new_password_never_exceeds_what_bcrypt_reads(string $password, ?string $expectedError): void
    {
        $user = $this->userWithOldPassword();

        $component = $this->submit(Password::createToken($user), $user->email, $password);

        $this->assertPasswordLengthOutcome($expectedError, $component->errors()->get('password'));
        $this->assertTrue(Hash::check($expectedError === null ? $password : self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_other_sessions_are_logged_out_after_the_reset(): void
    {
        $user = $this->userWithOldPassword();
        $oldHash = $user->password;

        $this->submit(Password::createToken($user), $user->email);
        $this->flushSession();
        auth()->forgetGuards();

        $this->actingAs($user->refresh())
            ->withSession(['password_hash_web' => $oldHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_the_reset_is_logged(): void
    {
        $user = $this->userWithOldPassword();

        $this->submit(Password::createToken($user), $user->email);

        $log = ActivityLog::where('action', ActivityAction::PasswordReset)->sole();
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_a_failed_reset_is_not_logged_as_a_reset(): void
    {
        $user = $this->userWithOldPassword();

        $this->submit('jeton-invalide', $user->email);

        $this->assertSame(0, ActivityLog::where('action', ActivityAction::PasswordReset)->count());
    }

    public function test_failed_attempts_are_rate_limited_per_ip_even_with_a_valid_token_afterwards(): void
    {
        $user = $this->userWithOldPassword();
        $token = Password::createToken($user);

        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->submit('jeton-invalide-'.$attempt, $user->email)->assertHasErrors(['email']);
        }

        $this->submit($token, $user->email)->assertHasErrors(['email']);
        $this->assertTrue(Hash::check(self::OLD_PASSWORD, $user->refresh()->password));
    }

    public function test_a_deactivated_account_can_reset_but_still_cannot_log_in(): void
    {
        $user = $this->userWithOldPassword();
        $user->forceFill(['is_active' => false])->save();

        $this->submit(Password::createToken($user), $user->email)->assertHasNoErrors();

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', self::NEW_PASSWORD)
            ->call('login')
            ->assertHasErrors(['email']);
        $this->assertGuest();
    }

    private function userWithOldPassword(): User
    {
        return User::factory()->create(['password' => self::OLD_PASSWORD]);
    }

    private function submit(string $token, string $email, string $password = self::NEW_PASSWORD, ?string $confirmation = null): Testable
    {
        return Livewire::test(ResetPassword::class, ['token' => $token])
            ->set('email', $email)
            ->set('password', $password)
            ->set('password_confirmation', $confirmation ?? $password)
            ->call('resetPassword');
    }
}
