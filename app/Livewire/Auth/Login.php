<?php

namespace App\Livewire\Auth;

use App\Events\InactiveAccountLoginAttempted;
use App\Models\User;
use App\Support\Duration;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Connexion par email et mot de passe, limitée par couple email et IP puis par IP seule
 * (docs/security.md § 10).
 */
#[Layout('components.layouts.guest')]
#[Title('Connexion')]
class Login extends Component
{
    private const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    /**
     * Limite par IP, tous emails confondus : sans elle, un robot qui change d'email
     * à chaque essai n'atteint jamais la limite email+IP. Même ordre de grandeur
     * que l'inscription (`Register`).
     */
    private const IP_MAX_ATTEMPTS = 20;

    private const IP_DECAY_SECONDS = 600;

    /**
     * Valeur du paramètre `session` posé par la redirection d'un invité après une action
     * (voir `redirectGuestsTo` dans bootstrap/app.php) : la page explique que la session a expiré.
     */
    public const SESSION_EXPIRED = 'expiree';

    #[Locked]
    public bool $sessionExpired = false;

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
                'email' => ['bail', 'required', 'string', 'max:'.User::EMAIL_MAX_LENGTH, 'email'],
                'password' => ['required', 'string', 'max:255'],
            ]);

            $this->ensureIsNotRateLimited();
        } catch (ValidationException $exception) {
            $this->reset('password');

            throw $exception;
        }

        $user = User::where('email', $this->email)->first();

        if (! $this->passwordMatches($user)) {
            $this->hitRateLimiters();
            event(new Failed('web', $user, ['email' => $this->email]));
            $this->addError('email', __('auth.failed'));
            $this->reset('password');

            return;
        }

        if (! $user->is_active) {
            $this->hitRateLimiters();
            event(new InactiveAccountLoginAttempted($user));
            $this->addError('email', __('auth.inactive', ['email' => config('legal.contact_email')]));
            $this->reset('password');

            return;
        }

        // Seul le compteur email+IP est remis à zéro : un compte valide ne doit pas
        // permettre d'effacer le compteur par IP.
        RateLimiter::clear($this->throttleKey());

        Auth::login($user, $this->remember);
        session()->regenerate();

        $this->redirectIntended(default: route('dashboard'));
    }

    public function mount(): void
    {
        $this->sessionExpired = request()->query('session') === self::SESSION_EXPIRED;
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
        $blockedKey = $this->blockedThrottleKey();

        if ($blockedKey === null) {
            return;
        }

        event(new Lockout(request()));

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', [
                'delay' => Duration::format(RateLimiter::availableIn($blockedKey)),
            ]),
        ]);
    }

    /**
     * Clé du compteur qui bloque la requête (email+IP, sinon IP seule), ou null.
     */
    private function blockedThrottleKey(): ?string
    {
        if (RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return $this->throttleKey();
        }

        if (RateLimiter::tooManyAttempts($this->ipThrottleKey(), self::IP_MAX_ATTEMPTS)) {
            return $this->ipThrottleKey();
        }

        return null;
    }

    private function hitRateLimiters(): void
    {
        RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);
        RateLimiter::hit($this->ipThrottleKey(), self::IP_DECAY_SECONDS);
    }

    private function ipThrottleKey(): string
    {
        return 'login-ip|'.request()->ip();
    }

    private function throttleKey(): string
    {
        return Str::transliterate($this->email.'|'.request()->ip());
    }
}
