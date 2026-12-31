<?php

namespace App\Livewire\Profile;

use App\Enums\ActivityAction;
use App\Livewire\Auth\Register;
use App\Livewire\Concerns\ConfirmsCurrentPassword;
use App\Livewire\Concerns\DismissesSuccessMessage;
use App\Livewire\Concerns\LogsOutOtherDevices;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ApiTokenService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Changement du mot de passe du compte connecté (profil) : il révoque les jetons de l'API et
 * déconnecte les autres sessions.
 */
class UpdatePassword extends Component
{
    use ConfirmsCurrentPassword;
    use DismissesSuccessMessage;
    use LogsOutOtherDevices;

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** Jetons d'API révoqués par le dernier changement (message de succès). */
    #[Locked]
    public int $revokedTokens = 0;

    /**
     * Change le mot de passe de l'utilisateur connecté, puis déconnecte ses
     * autres sessions (le middleware `auth.session` fait le reste).
     */
    public function save(ActivityLogger $activityLogger, ApiTokenService $apiTokens): void
    {
        $this->beginAction();

        try {
            $validated = $this->validate([
                'current_password' => ['required', 'string', 'max:255'],
                'password' => [...Register::newPasswordRules(), 'confirmed', 'different:current_password'],
            ]);

            $isConfirmed = $this->currentPasswordIsConfirmed('current_password', $validated['current_password'], 'password-change');
        } catch (ValidationException $exception) {
            $this->resetPasswordFields();

            throw $exception;
        }

        $this->resetPasswordFields();

        if (! $isConfirmed) {
            return;
        }

        /** @var User $user */
        $user = Auth::user();
        $user->update(['password' => $validated['password']]);
        $this->revokedTokens = $apiTokens->revokeAll($user);
        $activityLogger->record(ActivityAction::PasswordChanged, $user);

        $this->logoutOtherDevicesKeepingThisOne($validated['password']);
        session()->regenerate();

        $this->saved = true;
    }

    public function render(): View
    {
        return view('livewire.profile.update-password');
    }

    protected function clearFeedback(): void
    {
        $this->saved = false;
        $this->revokedTokens = 0;
    }

    private function resetPasswordFields(): void
    {
        $this->reset('current_password', 'password', 'password_confirmation');
    }
}
