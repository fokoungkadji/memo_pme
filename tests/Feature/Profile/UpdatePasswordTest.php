<?php

namespace Tests\Feature\Profile;

use App\Enums\ActivityAction;
use App\Livewire\Profile\UpdatePassword;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Auth\PasswordLengthCases;
use Tests\TestCase;

class UpdatePasswordTest extends TestCase
{
    use PasswordLengthCases;
    use RefreshDatabase;

    private const CURRENT_PASSWORD = 'Ancien-mot-de-passe42';

    private const NEW_PASSWORD = 'Nouveau-mot-de-passe77';

    private function userWithKnownPassword(): User
    {
        return User::factory()->create(['password' => self::CURRENT_PASSWORD]);
    }

    public function test_a_user_can_change_their_password(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('current_password', '')
            ->assertSet('password', '')
            ->assertSet('password_confirmation', '')
            ->assertSee('Votre mot de passe a été modifié.');

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->refresh()->password));
    }

    public function test_the_current_password_is_required(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertHasErrors(['current_password' => 'required']);

        $this->assertTrue(Hash::check(self::CURRENT_PASSWORD, $user->refresh()->password));
    }

    public function test_a_wrong_current_password_is_rejected(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', 'Mauvais-mot-de-passe1')
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertHasErrors(['current_password'])
            ->assertSee('Le mot de passe saisi est incorrect.')
            ->assertSet('password', '');

        $this->assertTrue(Hash::check(self::CURRENT_PASSWORD, $user->refresh()->password));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function weakPasswords(): array
    {
        return [
            'trop court' => ['Court1a'],
            'sans majuscule' => ['sans-majuscule-123'],
            'sans minuscule' => ['SANS-MINUSCULE-123'],
            'sans chiffre' => ['Sans-chiffre-du-tout'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_a_weak_new_password_is_rejected(string $weakPassword): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', $weakPassword)
            ->set('password_confirmation', $weakPassword)
            ->call('save')
            ->assertHasErrors(['password']);

        $this->assertTrue(Hash::check(self::CURRENT_PASSWORD, $user->refresh()->password));
    }

    #[DataProvider('passwordLengths')]
    public function test_the_new_password_never_exceeds_what_bcrypt_reads(string $password, ?string $expectedError): void
    {
        $user = $this->userWithKnownPassword();

        $component = Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', $password)
            ->set('password_confirmation', $password)
            ->call('save');

        $this->assertPasswordLengthOutcome($expectedError, $component->errors()->get('password'));
        $this->assertTrue(Hash::check($expectedError === null ? $password : self::CURRENT_PASSWORD, $user->refresh()->password));
    }

    public function test_the_confirmation_must_match(): void
    {
        Livewire::actingAs($this->userWithKnownPassword())
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', 'Autre-mot-de-passe99')
            ->call('save')
            ->assertHasErrors(['password' => 'confirmed']);
    }

    public function test_the_new_password_must_differ_from_the_current_one(): void
    {
        Livewire::actingAs($this->userWithKnownPassword())
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::CURRENT_PASSWORD)
            ->set('password_confirmation', self::CURRENT_PASSWORD)
            ->call('save')
            ->assertHasErrors(['password' => 'different']);
    }

    public function test_wrong_current_password_attempts_are_rate_limited(): void
    {
        $component = Livewire::actingAs($this->userWithKnownPassword())->test(UpdatePassword::class);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $component
                ->set('current_password', 'Mauvais-mot-de-passe1')
                ->set('password', self::NEW_PASSWORD)
                ->set('password_confirmation', self::NEW_PASSWORD)
                ->call('save');
        }

        $component
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertHasErrors(['current_password'])
            ->assertSee('Trop de tentatives');
    }

    public function test_the_current_session_stays_logged_in_after_the_change(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(
            Auth::guard('web')->hashPasswordForCookie($user->refresh()->password),
            session('password_hash_web'),
        );
    }

    public function test_other_sessions_are_logged_out_after_the_change(): void
    {
        $user = $this->userWithKnownPassword();
        $oldHash = $user->password;

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save');

        $this->flushSession();
        auth()->forgetGuards();

        $this->actingAs($user->refresh())
            ->withSession(['password_hash_web' => $oldHash])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_changing_the_password_is_logged_without_any_value(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save');

        $this->assertSame([ActivityAction::PasswordChanged], $user->activityLogs()->pluck('action')->all());
        $this->assertSame(['id', 'user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'channel', 'ip_address', 'created_at'], array_keys($user->activityLogs()->firstOrFail()->getAttributes()));
    }

    public function test_a_refused_password_change_writes_no_log_line(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(UpdatePassword::class)
            ->set('current_password', 'Mauvais-mot-de-passe1')
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save');

        $this->assertSame(0, $user->activityLogs()->count());
    }

    public function test_the_current_password_attribute_is_translated_in_validation_errors(): void
    {
        Livewire::actingAs($this->userWithKnownPassword())
            ->test(UpdatePassword::class)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertSee('Le champ mot de passe actuel est obligatoire.');
    }

    public function test_the_success_message_is_cleared_by_the_next_action_of_another_form(): void
    {
        $user = $this->userWithKnownPassword();
        $component = Livewire::actingAs($user)->test(UpdatePassword::class);

        $component
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertSet('saved', true)
            ->assertSee('Votre mot de passe a été modifié.')
            ->call('dismissSuccessMessage', 'un-autre-composant')
            ->assertSet('saved', false)
            ->assertDontSee('Votre mot de passe a été modifié.');
    }

    public function test_a_failed_attempt_clears_the_previous_success_message(): void
    {
        $component = Livewire::actingAs($this->userWithKnownPassword())->test(UpdatePassword::class);

        $component
            ->set('current_password', self::CURRENT_PASSWORD)
            ->set('password', self::NEW_PASSWORD)
            ->set('password_confirmation', self::NEW_PASSWORD)
            ->call('save')
            ->assertSet('saved', true)
            ->set('current_password', 'Mauvais-mot-de-passe1')
            ->set('password', 'Autre-mot-de-passe88')
            ->set('password_confirmation', 'Autre-mot-de-passe88')
            ->call('save')
            ->assertSet('saved', false)
            ->assertDispatched('profile-action-started');
    }
}
