<?php

namespace App\Livewire\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Connexion')]
class Login extends Component
{
    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 60;

    public string $email = '';

    public string $password = '';

    public bool $remember = false;

    /**
     * Authentifie l'utilisateur, avec limitation des tentatives.
     */
    public function login(): void
    {
        $this->email = Str::lower(trim($this->email));

        try {
            $this->validate([
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', 'max:255'],
            ]);

            $this->ensureIsNotRateLimited();
        } catch (ValidationException $exception) {
            $this->reset('password');

            throw $exception;
        }

        $user = User::where('email', $this->email)->first();

        if (! $this->passwordMatches($user)) {
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);
            event(new Failed('web', $user, ['email' => $this->email]));
            $this->addError('email', __('auth.failed'));
            $this->reset('password');

            return;
        }

        if (! $user->is_active) {
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);
            $this->addError('email', __('auth.inactive'));
            $this->reset('password');

            return;
        }

        RateLimiter::clear($this->throttleKey());

        Auth::login($user, $this->remember);
        session()->regenerate();

        $this->redirectIntended(default: route('dashboard'));
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }

    /**
     * Compare le mot de passe, en dépensant le même temps de calcul
     * quand le compte n'existe pas (pas de fuite par le temps de réponse).
     *
     * @phpstan-assert-if-true User $user
     */
    private function passwordMatches(?User $user): bool
    {
        if ($user === null) {
            Hash::make($this->password);

            return false;
        }

        return Hash::check($this->password, $user->password);
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout(request()));

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'seconds' => RateLimiter::availableIn($this->throttleKey()),
            ]),
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate($this->email.'|'.request()->ip());
    }
}
