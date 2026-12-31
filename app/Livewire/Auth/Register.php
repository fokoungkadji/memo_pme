<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Rules\FitsBcryptLimit;
use App\Support\Duration;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Création d'un compte, limitée par IP. Les règles d'un nouveau mot de passe (`newPasswordRules()`)
 * servent aussi à la réinitialisation et au profil.
 */
#[Layout('components.layouts.guest')]
#[Title('Créer un compte')]
class Register extends Component
{
    public const MIN_LENGTH = 12;

    /**
     * Au-delà, bcrypt tronquerait le mot de passe (voir FitsBcryptLimit, qui compte aussi les octets).
     */
    public const MAX_LENGTH = 64;

    private const MAX_ATTEMPTS = 20;

    private const DECAY_SECONDS = 600;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * Crée le compte, connecte l'utilisateur et l'invite à valider son email
     * (l'email part via l'événement `Registered`).
     * Le cas UniqueConstraintViolationException couvre deux inscriptions
     * simultanées avec le même email.
     */
    public function register(): void
    {
        $this->email = Str::lower(trim($this->email));
        $this->name = trim($this->name);

        try {
            $this->ensureIsNotRateLimited();
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);

            $validated = $this->validate([
                'name' => ['required', 'string', 'max:255'],
                'email' => ['bail', 'required', 'string', 'max:'.User::EMAIL_MAX_LENGTH, 'email:rfc,filter', 'unique:users,email'],
                'password' => [...self::newPasswordRules(), 'confirmed'],
            ]);
        } catch (ValidationException $exception) {
            $this->reset('password', 'password_confirmation');

            throw $exception;
        }

        try {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->reset('password', 'password_confirmation');
            $this->addError('email', __('validation.custom.email.unique'));

            return;
        } catch (QueryException $exception) {
            report($exception);
            $this->reset('password', 'password_confirmation');
            $this->addError('email', __('auth.unexpected'));

            return;
        }

        $this->announceRegistration($user);

        Auth::login($user);
        session()->regenerate();

        $this->redirect(route('verification.notice'));
    }

    public function render(): View
    {
        return view('livewire.auth.register');
    }

    /**
     * Règles de complexité des mots de passe (inscription, profil et réinitialisation).
     */
    public static function passwordRules(): Password
    {
        return Password::min(self::MIN_LENGTH)->letters()->mixedCase()->numbers();
    }

    /**
     * Règles d'un mot de passe choisi par l'utilisateur (inscription, réinitialisation, profil) :
     * longueur bornée pour que bcrypt ne le tronque jamais, puis complexité.
     *
     * @return list<string|ValidationRule|Password>
     */
    public static function newPasswordRules(): array
    {
        return ['required', 'string', 'max:'.self::MAX_LENGTH, new FitsBcryptLimit, self::passwordRules()];
    }

    /**
     * Émet `Registered` (email de validation, journal). Une panne d'envoi de l'email ne doit pas
     * laisser un compte créé mais non connecté : elle est rapportée, et la page d'invitation
     * permet de renvoyer l'email.
     */
    private function announceRegistration(User $user): void
    {
        try {
            event(new Registered($user));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        throw ValidationException::withMessages([
            'email' => __('auth.register_throttle', [
                'delay' => Duration::format(RateLimiter::availableIn($this->throttleKey())),
            ]),
        ]);
    }

    private function throttleKey(): string
    {
        return 'register|'.request()->ip();
    }
}
