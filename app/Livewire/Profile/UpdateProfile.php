<?php

namespace App\Livewire\Profile;

use App\Enums\ActivityAction;
use App\Enums\VerificationEmailOutcome;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Concerns\ConfirmsCurrentPassword;
use App\Livewire\Concerns\DismissesSuccessMessage;
use App\Livewire\Concerns\LimitsAttempts;
use App\Livewire\Concerns\LogsOutOtherDevices;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/** Modification du nom et de l'adresse email du compte connecté (profil). */
class UpdateProfile extends Component
{
    use ConfirmsCurrentPassword;
    use DismissesSuccessMessage;
    use LimitsAttempts;
    use LogsOutOtherDevices;

    public string $name = '';

    public string $email = '';

    public string $current_password = '';

    /**
     * Issue de l'envoi de l'email de validation qui vient de suivre un changement d'email ;
     * null tant qu'aucun envoi n'a eu lieu pendant cette visite de la page.
     */
    #[Locked]
    public ?VerificationEmailOutcome $verificationOutcome = null;

    /**
     * Secondes avant de pouvoir redemander l'email de validation, quand la limite de renvoi
     * a bloqué l'envoi ; null sinon.
     */
    #[Locked]
    public ?int $verificationRetryAfter = null;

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
    public function save(ActivityLogger $activityLogger): void
    {
        $this->beginAction();
        $user = $this->currentUser();

        $this->name = trim($this->name);
        $this->email = Str::lower(trim($this->email));

        // La règle plus stricte ne vaut que pour une nouvelle adresse : un compte plus ancien doit
        // pouvoir changer son nom.
        $emailRule = $this->email === Str::lower($user->email) ? 'email' : 'email:rfc,filter';

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'max:'.User::EMAIL_MAX_LENGTH, $emailRule, Rule::unique('users', 'email')->ignore($user->id)],
        ], [
            'email.unique' => __('profile.email_taken'),
        ]);

        $emailChanged = $validated['email'] !== Str::lower($user->email);
        $nameChanged = $validated['name'] !== $user->name;

        if ($emailChanged && ! $this->passwordIsConfirmed()) {
            return;
        }

        $currentPassword = $this->current_password;
        $this->reset('current_password');
        $previousEmail = $user->email;
        $previousEmailWasVerified = $user->hasVerifiedEmail();

        if (! $this->persist($user, $validated, $emailChanged)) {
            return;
        }

        $this->recordChanges($activityLogger, $user, $nameChanged, $emailChanged);

        if ($nameChanged) {
            $this->dispatch('profile-name-updated', name: $user->name);
        }

        if ($emailChanged) {
            $this->logoutOtherDevicesKeepingThisOne($currentPassword);
            $this->sendVerificationEmail($user);

            if ($previousEmailWasVerified) {
                $this->warnPreviousAddress($previousEmail);
            }
        }

        $this->saved = true;
    }

    public function render(): View
    {
        return view('livewire.profile.update-profile', [
            'emailIsVerified' => $this->currentUser()->hasVerifiedEmail(),
            'verificationOutcome' => $this->verificationOutcome,
            'verificationRetryMinutes' => $this->verificationRetryAfter === null
                ? null
                : max(1, (int) ceil($this->verificationRetryAfter / 60)),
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
        // Avant `fill()` : la demande de réinitialisation est rangée sous l'ancienne adresse.
        if ($emailChanged) {
            Password::deleteToken($user);
        }

        $user->fill($validated);

        if ($emailChanged) {
            $this->handleEmailChange($user);
        }

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            $this->addError('email', __('profile.email_taken'));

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
     * « Renvoyer » : sans elle, alterner les adresses ferait de l'application un relais de
     * courrier. Une limite atteinte ou une panne d'envoi n'annule pas le changement : la panne
     * est rapportée (journal Laravel), et l'utilisateur peut renvoyer l'email depuis le bandeau,
     * qui dit honnêtement ce qui s'est passé.
     */
    private function sendVerificationEmail(User $user): void
    {
        $limits = VerifyEmail::resendLimits($user);
        $blockedLimit = $this->blockedLimit($limits);

        if ($blockedLimit !== null) {
            $this->verificationOutcome = VerificationEmailOutcome::Throttled;
            $this->verificationRetryAfter = RateLimiter::availableIn($blockedLimit['key']);

            return;
        }

        $this->hitLimits($limits);

        try {
            $user->sendEmailVerificationNotification();
            $this->verificationOutcome = VerificationEmailOutcome::Sent;
        } catch (Throwable $exception) {
            report($exception);
            $this->verificationOutcome = VerificationEmailOutcome::Failed;
        }
    }

    /**
     * Prévient l'ancienne adresse que l'email du compte a changé. Seulement si elle avait été
     * validée : une adresse jamais prouvée peut appartenir à un tiers, à qui l'application
     * n'a pas à écrire. Comme elle n'est plus validée après un changement, chaque adresse
     * reçoit au plus une alerte. Une panne d'envoi est rapportée et n'annule rien.
     */
    private function warnPreviousAddress(string $previousEmail): void
    {
        try {
            Notification::route('mail', $previousEmail)->notify(new EmailChangedNotification(now()));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    protected function clearFeedback(): void
    {
        $this->saved = false;
        $this->verificationOutcome = null;
        $this->verificationRetryAfter = null;
    }

    /**
     * Journalise ce qui a changé, sans aucune valeur : ni ancien ni nouveau nom ou email.
     */
    private function recordChanges(ActivityLogger $activityLogger, User $user, bool $nameChanged, bool $emailChanged): void
    {
        if ($nameChanged) {
            $activityLogger->record(ActivityAction::ProfileUpdated, $user);
        }

        if ($emailChanged) {
            $activityLogger->record(ActivityAction::EmailChanged, $user);
        }
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
