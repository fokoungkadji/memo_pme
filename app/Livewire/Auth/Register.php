<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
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

#[Layout('components.layouts.guest')]
#[Title('Créer un compte')]
class Register extends Component
{
    public const MIN_LENGTH = 12;

    private const MAX_ATTEMPTS = 20;

    private const DECAY_SECONDS = 600;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * Crée le compte puis connecte l'utilisateur.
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
                'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'max:255', 'confirmed', self::passwordRules()],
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

        event(new Registered($user));

        Auth::login($user);
        session()->regenerate();

        $this->redirect(route('dashboard'));
    }

    public function render(): View
    {
        return view('livewire.auth.register');
    }

    /**
     * Règles de complexité des mots de passe (réutilisables pour la tâche 9).
     */
    public static function passwordRules(): Password
    {
        return Password::min(self::MIN_LENGTH)->letters()->mixedCase()->numbers();
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        throw ValidationException::withMessages([
            'email' => __('auth.register_throttle', [
                'seconds' => RateLimiter::availableIn($this->throttleKey()),
            ]),
        ]);
    }

    private function throttleKey(): string
    {
        return 'register|'.request()->ip();
    }
}
