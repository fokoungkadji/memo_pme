<?php

namespace Tests\Feature\Auth;

use App\Enums\ActivityAction;
use App\Livewire\Auth\Register;
use App\Models\ActivityLog;
use App\Models\User;
use App\Rules\FitsBcryptLimit;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use PasswordLengthCases;
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Mot-de-passe-solide42';

    public function test_registration_page_is_displayed_to_guests(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Créer un compte');
    }

    public function test_registration_page_shows_the_live_password_strength_meter(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Force du mot de passe')
            ->assertSee('id="password-too-long"', false)
            ->assertSee('Entre '.Register::MIN_LENGTH.' et '.Register::MAX_LENGTH.' caractères, avec au moins une majuscule, une minuscule et un chiffre.')
            // Les critères et le message de confirmation sont rendus par Alpine.data('passwordFields') (resources/js/app.js).
            ->assertSee('x-data="passwordFields($wire.$entangle(\'password\'), $wire.$entangle(\'password_confirmation\'), '.Register::MIN_LENGTH.', '.Register::MAX_LENGTH.', '.FitsBcryptLimit::MAX_BYTES.')"', false);
    }

    public function test_the_password_error_marks_the_field_only_through_the_alpine_sync(): void
    {
        // syncAria() (resources/js/app.js) retire aria-invalid et la référence à l'erreur
        // dès que l'erreur est masquée, puis les remet si elle réapparaît.
        Livewire::test(Register::class)
            ->set('password', 'court')
            ->call('register')
            ->assertSeeHtml('x-ref="password"')
            ->assertSeeHtml('x-effect="syncAria"')
            ->assertSeeHtml('aria-invalid="true"')
            ->assertSeeHtml('aria-describedby="password-help password-too-long password-strength password-error"');
    }

    public function test_a_weak_password_and_a_wrong_confirmation_are_both_displayed(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Alice')
            ->set('email', 'alice@example.com')
            ->set('password', 'court')
            ->set('password_confirmation', 'autre')
            ->call('register')
            ->assertSee('Les deux mots de passe ne sont pas identiques.')
            ->assertSee('au moins 12 caractères');
    }

    public function test_authenticated_users_are_redirected_away_from_registration(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('register'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_a_user_can_register_with_valid_data(): void
    {
        Event::fake([Registered::class]);

        Livewire::test(Register::class)
            ->set('name', 'Awa Ndiaye')
            ->set('email', 'awa@example.com')
            ->set('password', self::STRONG_PASSWORD)
            ->set('password_confirmation', self::STRONG_PASSWORD)
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'awa@example.com')->firstOrFail();
        $this->assertSame('Awa Ndiaye', $user->name);
        $this->assertTrue($user->is_active);
        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(Registered::class);
    }

    public function test_the_password_is_hashed_in_the_database(): void
    {
        $this->registerWith(['password' => self::STRONG_PASSWORD, 'password_confirmation' => self::STRONG_PASSWORD]);

        $stored = User::where('email', 'awa@example.com')->firstOrFail()->getRawOriginal('password');

        $this->assertNotSame(self::STRONG_PASSWORD, $stored);
        $this->assertTrue(Hash::check(self::STRONG_PASSWORD, $stored));
    }

    public function test_the_email_is_stored_trimmed_and_in_lowercase(): void
    {
        $this->registerWith(['email' => '  Awa@Example.COM ']);

        $this->assertDatabaseHas('users', ['email' => 'awa@example.com']);
    }

    public function test_registration_fails_when_the_email_is_already_used(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        $this->registerWith(['email' => 'AWA@example.com'])
            ->assertHasErrors(['email' => 'unique'])
            ->assertSee('Cette adresse email est déjà utilisée');

        $this->assertSame(1, User::count());
        $this->assertGuest();
    }

    public function test_required_fields_are_reported_in_french(): void
    {
        Livewire::test(Register::class)
            ->call('register')
            ->assertHasErrors(['name' => 'required', 'email' => 'required', 'password' => 'required'])
            ->assertSee('Le champ nom est obligatoire.');
    }

    public function test_the_email_must_be_valid(): void
    {
        $this->registerWith(['email' => 'pas-un-email'])
            ->assertHasErrors(['email' => 'email']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function weakPasswords(): array
    {
        return [
            'trop court' => ['Court1aA', 'Court1aA'],
            'sans majuscule' => ['motdepasse-solide42', 'motdepasse-solide42'],
            'sans chiffre' => ['Mot-de-passe-solide', 'Mot-de-passe-solide'],
            'confirmation différente' => [self::STRONG_PASSWORD, 'Autre-mot-de-passe42'],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_weak_or_unconfirmed_passwords_are_rejected(string $password, string $confirmation): void
    {
        $this->registerWith(['password' => $password, 'password_confirmation' => $confirmation])
            ->assertHasErrors(['password']);

        $this->assertSame(0, User::count());
        $this->assertGuest();
    }

    #[DataProvider('passwordLengths')]
    public function test_the_password_never_exceeds_what_bcrypt_reads(string $password, ?string $expectedError): void
    {
        $component = $this->registerWith(['password' => $password, 'password_confirmation' => $password]);

        $this->assertPasswordLengthOutcome($expectedError, $component->errors()->get('password'));
        $this->assertSame($expectedError === null ? 1 : 0, User::count());

        if ($expectedError === null) {
            $this->assertTrue(Hash::check($password, (string) User::sole()->password));
        }
    }

    public function test_the_password_fields_are_cleared_after_a_validation_failure(): void
    {
        $this->registerWith(['email' => 'pas-un-email'])
            ->assertHasErrors(['email'])
            ->assertSet('password', '')
            ->assertSet('password_confirmation', '');
    }

    public function test_the_name_has_a_maximum_length(): void
    {
        $this->registerWith(['name' => str_repeat('a', 256)])
            ->assertHasErrors(['name' => 'max']);
    }

    public function test_a_script_in_the_name_is_escaped_when_displayed(): void
    {
        $this->registerWith(['name' => '<script>alert(1)</script>']);

        $this->actingAs(User::where('email', 'awa@example.com')->firstOrFail()->forceFill(['email_verified_at' => now()]))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_registrations_are_rate_limited_per_ip(): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->registerWith(['email' => "user{$attempt}@example.com"]);
            Auth::logout();
        }

        $this->registerWith(['email' => 'user21@example.com'])
            ->assertHasErrors(['email'])
            ->assertSee('Trop de créations de compte');

        $this->assertDatabaseMissing('users', ['email' => 'user21@example.com']);
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function registerWith(array $overrides = []): Testable
    {
        $data = array_merge([
            'name' => 'Awa Ndiaye',
            'email' => 'awa@example.com',
            'password' => self::STRONG_PASSWORD,
            'password_confirmation' => self::STRONG_PASSWORD,
        ], $overrides);

        $component = Livewire::test(Register::class);

        foreach ($data as $field => $value) {
            $component->set($field, $value);
        }

        return $component->call('register');
    }

    public function test_a_mail_server_failure_does_not_break_the_registration(): void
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

        Livewire::test(Register::class)
            ->set('name', 'Awa Ndiaye')
            ->set('email', 'awa@example.com')
            ->set('password', self::STRONG_PASSWORD)
            ->set('password_confirmation', self::STRONG_PASSWORD)
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'awa@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, ActivityLog::where('action', ActivityAction::Register)->count());
    }
}
