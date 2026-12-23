<?php

namespace Tests\Feature\Api;

use App\Enums\ActivityAction;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Profile\UpdatePassword;
use App\Livewire\Profile\UpdateProfile;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class TokenRevocationOnPasswordChangeTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;

    private const CURRENT_PASSWORD = 'Ancien-mot-de-passe42';

    private const NEW_PASSWORD = 'Nouveau-mot-de-passe77';

    public function test_changing_the_password_on_the_profile_page_revokes_every_token(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT_PASSWORD]);
        $token = $this->tokenFor($user);
        $this->tokenFor($user);

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(0, PersonalAccessToken::query()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_resetting_a_forgotten_password_revokes_every_token(): void
    {
        $user = User::factory()->create();
        $this->tokenFor($user);

        Livewire::test(ResetPassword::class, ['token' => Password::createToken($user)])
            ->set('email', $user->email)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('resetPassword')
            ->assertHasNoErrors();

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_the_tokens_of_other_users_are_kept(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT_PASSWORD]);
        $other = User::factory()->create();
        $this->tokenFor($other);

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, $other->tokens()->count());
    }

    public function test_updating_another_field_keeps_the_tokens(): void
    {
        $user = User::factory()->create();
        $this->tokenFor($user);

        $user->update(['name' => 'Nouveau nom']);

        $this->assertSame(1, $user->tokens()->count());
    }

    /**
     * Changer l'email déconnecte les autres appareils : Laravel réécrit alors le hash du même
     * mot de passe (`logoutOtherDevices()`). Ce n'est pas un nouveau mot de passe : les jetons restent.
     */
    public function test_changing_the_email_keeps_the_tokens(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT_PASSWORD]);
        $this->tokenFor($user);
        $hashBefore = $user->password;

        Livewire::actingAs($user)
            ->test(UpdateProfile::class)
            ->set('email', 'nouvelle-adresse@example.test')
            ->set('current_password', self::CURRENT_PASSWORD)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNotSame($hashBefore, $user->refresh()->password, 'Le scénario suppose que le hash a été réécrit.');
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_a_new_hash_of_the_same_password_keeps_the_tokens(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT_PASSWORD]);
        $this->tokenFor($user);

        $user->forceFill(['password' => Hash::make(self::CURRENT_PASSWORD)])->save();

        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_each_token_revoked_by_a_password_change_is_logged(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT_PASSWORD]);
        $this->tokenFor($user);
        $this->tokenFor($user);

        $this->changePassword($user);

        $this->assertSame(2, ActivityLog::query()->where('action', ActivityAction::ApiTokenRevoked)->where('user_id', $user->id)->count());
        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::PasswordChanged)->count());
    }

    public function test_the_success_message_says_how_many_tokens_were_revoked(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT_PASSWORD]);
        $this->tokenFor($user);
        $this->tokenFor($user);

        $this->changePassword($user)
            ->assertSee('Vos 2 jetons d’accès à l’API ont été révoqués');
    }

    public function test_the_success_message_does_not_speak_of_tokens_when_there_was_none(): void
    {
        $user = User::factory()->create(['password' => self::CURRENT_PASSWORD]);

        $this->changePassword($user)
            ->assertSee('Votre mot de passe a été modifié.')
            ->assertDontSee('jeton');

        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::ApiTokenRevoked)->count());
    }

    public function test_the_login_page_says_the_tokens_were_revoked_after_a_reset(): void
    {
        $user = User::factory()->create();
        $this->tokenFor($user);

        Livewire::test(ResetPassword::class, ['token' => Password::createToken($user)])
            ->set('email', $user->email)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('resetPassword');

        $this->assertStringContainsString('Votre jeton d’accès à l’API a été révoqué', (string) session('status'));
        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::ApiTokenRevoked)->count());
    }

    private function changePassword(User $user): Testable
    {
        return Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertHasNoErrors();
    }
}
