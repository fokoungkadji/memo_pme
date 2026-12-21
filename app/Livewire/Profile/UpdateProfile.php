<?php

namespace App\Livewire\Profile;

use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Concerns\ConfirmsCurrentPassword;
use App\Livewire\Concerns\LimitsAttempts;
use App\Livewire\Concerns\LogsOutOtherDevices;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class UpdateProfile extends Component
{
    use ConfirmsCurrentPassword;
    use LimitsAttempts;
    use LogsOutOtherDevices;

    public string $name = '';

    public string $email = '';

    public string $current_password = '';

    public bool $saved = false;

    public function mount(): void
    {
        $user = $this->currentUser();

        $this->name = $user->name;
        $this->email = $user->email;
    }

    /**
     * Enregistre le nom et l'email de l'utilisateur connecté, et seulement le sien :
     * aucun identifiant n'est reçu du navigateur. Changer l'email demande le mot
     * de passe actuel et déconnecte les autres sessions.
     */
    public function save(): void
    {
        $this->saved = false;
        $user = $this->currentUser();

        $this->name = trim($this->name);
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $emailChanged = $validated['email'] !== Str::lower($user->email);

        if ($emailChanged && ! $this->passwordIsConfirmed()) {
            return;
        }

        $currentPassword = $this->current_password;
        $this->reset('current_password');

        if (! $this->persist($user, $validated, $emailChanged)) {
            return;
        }

        if ($emailChanged) {
            $this->logoutOtherDevicesKeepingThisOne($currentPassword);
            $this->sendVerificationEmail($user);
        }

        $this->saved = true;
    }

    public function render(): View
    {
        return view('livewire.profile.update-profile', [
            'emailIsVerified' => $this->currentUser()->hasVerifiedEmail(),
        ]);
    }

    /**
     * Enregistre en une seule écriture. Renvoie false (avec l'erreur affichée)
     * si l'email a été pris entre-temps ou si la base échoue.
     *
     * @param  array{name: string, email: string}  $validated
     */
    private function persist(User $user, array $validated, bool $emailChanged): bool
    {
        $user->fill($validated);

        if ($emailChanged) {
            $this->handleEmailChange($user);
        }

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            $this->addError('email', __('validation.custom.email.unique'));

            return false;
        } catch (QueryException $exception) {
            report($exception);
            $this->addError('email', __('auth.unexpected'));

            return false;
        }

        return true;
    }

    /**
     * Vérifie le mot de passe actuel (obligatoire pour changer l'email).
     */
    private function passwordIsConfirmed(): bool
    {
        try {
            $validated = $this->validate(['current_password' => ['required', 'string', 'max:255']]);
            $isConfirmed = $this->currentPasswordIsConfirmed('current_password', $validated['current_password'], 'email-change');
        } catch (ValidationException $exception) {
            $this->reset('current_password');

            throw $exception;
        }

        if (! $isConfirmed) {
            $this->reset('current_password');
        }

        return $isConfirmed;
    }

    /**
     * Un nouvel email n'est plus considéré comme vérifié. Appelée avant l'enregistrement,
     * pour une seule écriture ; l'email de validation part après (`sendVerificationEmail()`).
     */
    private function handleEmailChange(User $user): void
    {
        $user->email_verified_at = null;
    }

    /**
     * Envoie l'email de validation à la nouvelle adresse, avec la même limite que le bouton
     * « Renvoyer » : sans elle, alterner les adresses ferait de l'application un relais de
     * courrier. Une limite atteinte ou une panne d'envoi n'annule pas le changement : la panne
     * est rapportée, et l'utilisateur peut renvoyer l'email depuis le bandeau.
     */
    private function sendVerificationEmail(User $user): void
    {
        $limits = VerifyEmail::resendLimits($user);

        if ($this->blockedLimit($limits) !== null) {
            return;
        }

        $this->hitLimits($limits);

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
