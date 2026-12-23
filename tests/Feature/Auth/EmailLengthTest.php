<?php

namespace Tests\Feature\Auth;

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Profile\UpdateProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Une adresse email compte 254 caractères au plus (RFC 5321) : la même limite, avec le même
 * message, sur tous les formulaires qui en demandent une. Le champ du navigateur la reprend.
 */
class EmailLengthTest extends TestCase
{
    use RefreshDatabase;

    private const string TOO_LONG = 'L’adresse email ne doit pas dépasser 254 caractères.';

    private const string PASSWORD = 'Mot-de-passe-solide42';

    /**
     * Adresse valide de la longueur demandée (libellés de domaine de 62 caractères au plus).
     */
    private static function emailOfLength(int $length): string
    {
        $domain = str_repeat('b', 62).'.'.str_repeat('c', 62).'.'.str_repeat('d', $length - 64 - 1 - 62 - 1 - 62 - 1 - 4).'.com';

        return str_repeat('a', 64).'@'.$domain;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forms(): array
    {
        return ['inscription' => ['register'], 'connexion' => ['login'], 'mot de passe oublié' => ['forgot'], 'réinitialisation' => ['reset'], 'profil' => ['profile']];
    }

    #[DataProvider('forms')]
    public function test_an_email_of_254_characters_passes_the_length_rule(string $form): void
    {
        $email = self::emailOfLength(254);
        $this->assertSame(254, strlen($email));

        // La connexion et la réinitialisation peuvent répondre « compte inconnu » : seuls la
        // longueur et le format comptent ici.
        $errors = $this->submit($form, $email)->errors()->get('email');
        $this->assertNotContains(self::TOO_LONG, $errors);
        $this->assertNotContains('Le champ adresse email doit être une adresse email valide.', $errors);
    }

    #[DataProvider('forms')]
    public function test_an_email_of_255_characters_gets_the_length_message(string $form): void
    {
        $this->assertSame([self::TOO_LONG], $this->submit($form, self::emailOfLength(255))->errors()->get('email'));
    }

    public function test_the_email_fields_of_the_browser_stop_at_254_characters(): void
    {
        foreach (['register', 'login', 'password.request'] as $routeName) {
            $this->get(route($routeName))->assertSee('maxlength="254"', false);
        }

        $this->actingAs(User::factory()->create())->get(route('profile'))->assertSee('maxlength="254"', false);
    }

    private function submit(string $form, string $email): Testable
    {
        return match ($form) {
            'register' => Livewire::test(Register::class)
                ->set('name', 'Awa Ndiaye')->set('email', $email)
                ->set('password', self::PASSWORD)->set('password_confirmation', self::PASSWORD)
                ->call('register'),
            'login' => Livewire::test(Login::class)->set('email', $email)->set('password', self::PASSWORD)->call('login'),
            'forgot' => Livewire::test(ForgotPassword::class)->set('email', $email)->call('sendLink'),
            'reset' => Livewire::test(ResetPassword::class, ['token' => Password::createToken(User::factory()->create())])
                ->set('email', $email)
                ->set('password', self::PASSWORD)->set('password_confirmation', self::PASSWORD)
                ->call('resetPassword'),
            'profile' => Livewire::actingAs(User::factory()->create(['password' => self::PASSWORD]))
                ->test(UpdateProfile::class)
                ->set('email', $email)->set('current_password', self::PASSWORD)
                ->call('save'),
        };
    }
}
