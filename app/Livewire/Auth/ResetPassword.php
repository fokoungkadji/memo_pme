<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\LimitsAttempts;
use App\Models\User;
use App\Services\ApiTokenService;
use App\Support\Duration;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Choix d'un nouveau mot de passe à partir du lien reçu par email. Les échecs sont limités par IP,
 * et les jetons de l'API sont révoqués.
 */
#[Layout('components.layouts.guest')]
#[Title('Nouveau mot de passe')]
class ResetPassword extends Component
{
    use LimitsAttempts;

    private const MAX_FAILURES = 10;

    private const DECAY_SECONDS = 600;

    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * Pourquoi le lien ne peut pas servir (invalide, expiré, trop d'essais), constaté dès
     * l'ouverture : la page le dit au lieu d'afficher un formulaire voué à l'échec. Null si
     * le lien est bon. À l'envoi, le broker reste seul juge.
     */
    #[Locked]
    public ?string $linkProblem = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = Str::lower(trim((string) request()->query('email', '')));
        $this->linkProblem = $this->findLinkProblem();
    }

    /**
     * Choisit le nouveau mot de passe. Le broker contrôle le jeton (expiration, usage unique,
     * email correspondant) et le supprime ; toute autre session de ce compte est
     * déconnectée par `AuthenticateSession`, puisque l'empreinte du mot de passe change.
     */
    public function resetPassword(): void
    {
        $this->email = Str::lower(trim($this->email));

        $limits = $this->limits();
        $this->throwIfTooManyAttempts($limits, 'email');

        try {
            $this->validate([
                'email' => ['bail', 'required', 'string', 'max:'.User::EMAIL_MAX_LENGTH, 'email'],
                'password' => [...Register::newPasswordRules(), 'confirmed'],
            ]);
        } catch (ValidationException $exception) {
            $this->reset('password', 'password_confirmation');

            throw $exception;
        }

        $revokedTokens = 0;
        $status = Password::reset(
            ['email' => $this->email, 'password' => $this->password, 'password_confirmation' => $this->password_confirmation, 'token' => $this->token],
            function (User $user, string $password) use (&$revokedTokens): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $revokedTokens = app(ApiTokenService::class)->revokeAll($user);

                event(new PasswordReset($user));
            },
        );

        $this->reset('password', 'password_confirmation');

        if ($status !== Password::PASSWORD_RESET) {
            $this->hitLimits($limits);
            $this->addError('email', __('passwords.invalid_link'));

            return;
        }

        session()->flash('status', $revokedTokens > 0
            ? __('passwords.reset').' '.trans_choice('profile.api_tokens_revoked', $revokedTokens)
            : __('passwords.reset'));
        $this->redirect(route('login'));
    }

    public function render(): View
    {
        return view('livewire.auth.reset-password');
    }

    /**
     * Même message pour un jeton faux, expiré ou un email inconnu : la page ne révèle pas
     * si un compte existe. Un échec compte dans la même limite que l'envoi du formulaire,
     * sinon l'ouverture de la page servirait à essayer des jetons.
     */
    private function findLinkProblem(): ?string
    {
        $limits = $this->limits();
        $blocked = $this->blockedLimit($limits);

        if ($blocked !== null) {
            return __('auth.too_many_requests', ['delay' => Duration::format(RateLimiter::availableIn($blocked['key']))]);
        }

        if ($this->email === '') {
            return __('passwords.invalid_link');
        }

        $user = Password::getUser(['email' => $this->email]);

        if ($user instanceof CanResetPassword && Password::tokenExists($user, $this->token)) {
            return null;
        }

        $this->hitLimits($limits);

        return __('passwords.invalid_link');
    }

    /**
     * Seuls les échecs sont comptés : un jeton se devine par essais répétés.
     *
     * @return list<array{key: string, max: int, decay: int}>
     */
    private function limits(): array
    {
        return [['key' => 'reset-password-ip|'.request()->ip(), 'max' => self::MAX_FAILURES, 'decay' => self::DECAY_SECONDS]];
    }
}
