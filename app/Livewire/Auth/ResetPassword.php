<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\LimitsAttempts;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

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

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = Str::lower(trim((string) request()->query('email', '')));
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
                'email' => ['required', 'string', 'email', 'max:255'],
                'password' => ['required', 'string', 'max:255', 'confirmed', Register::passwordRules()],
            ]);
        } catch (ValidationException $exception) {
            $this->reset('password', 'password_confirmation');

            throw $exception;
        }

        $status = Password::reset(
            ['email' => $this->email, 'password' => $this->password, 'password_confirmation' => $this->password_confirmation, 'token' => $this->token],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        $this->reset('password', 'password_confirmation');

        if ($status !== Password::PASSWORD_RESET) {
            $this->hitLimits($limits);
            $this->addError('email', __('passwords.invalid_link'));

            return;
        }

        session()->flash('status', __('passwords.reset'));
        $this->redirect(route('login'));
    }

    public function render(): View
    {
        return view('livewire.auth.reset-password');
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
