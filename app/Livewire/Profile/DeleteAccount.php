<?php

namespace App\Livewire\Profile;

use App\Exceptions\LastAdminException;
use App\Livewire\Concerns\ConfirmsCurrentPassword;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/** Suppression de son propre compte depuis le profil, confirmée par le mot de passe. */
class DeleteAccount extends Component
{
    use ConfirmsCurrentPassword;

    public string $password = '';

    /**
     * Supprime le compte de l'utilisateur connecté après confirmation par mot de passe.
     * Documents, fichiers, sessions et ligne de journal `account.deleted` : voir
     * AccountDeletionService, partagé avec l'espace d'administration.
     */
    public function delete(AccountDeletionService $accountDeletion): void
    {
        try {
            $validated = $this->validate(['password' => ['required', 'string', 'max:255']]);
            $isConfirmed = $this->currentPasswordIsConfirmed('password', $validated['password'], 'account-deletion');
        } catch (ValidationException $exception) {
            $this->reset('password');
            $this->announceFailedAttempt();

            throw $exception;
        }

        $this->reset('password');

        if (! $isConfirmed) {
            $this->announceFailedAttempt();

            return;
        }

        /** @var User $user */
        $user = Auth::user();

        try {
            $accountDeletion->delete($user);
        } catch (LastAdminException $exception) {
            $this->announceFailedAttempt();
            $this->addError('password', $exception->getMessage());

            return;
        }

        $this->endSession($user);

        // Posé après invalidate() : la nouvelle session (invitée) garde le message.
        session()->flash('status', __('profile.account_deleted'));
        $this->redirectRoute('home');
    }

    /**
     * Fenêtre de suppression annulée : le mot de passe saisi et son erreur sont effacés.
     */
    public function cancelDeletion(): void
    {
        $this->reset('password');
        $this->resetValidation();
    }

    /**
     * Efface les messages de succès des autres formulaires du profil (voir DismissesSuccessMessage).
     * Appelée seulement quand la suppression échoue : après une suppression réussie, l'utilisateur
     * n'existe plus et la page est redirigée, aucune requête ne doit partir derrière.
     */
    private function announceFailedAttempt(): void
    {
        $this->dispatch('profile-action-started', source: $this->getId());
    }

    public function render(): View
    {
        return view('livewire.profile.delete-account');
    }

    /**
     * Ferme la session de l'utilisateur supprimé. Le jeton « se souvenir de
     * moi » est vidé d'abord : sinon la déconnexion sauvegarderait l'utilisateur
     * et recréerait la ligne qui vient d'être supprimée.
     */
    private function endSession(User $user): void
    {
        $user->setRememberToken('');
        Auth::guard('web')->logout();

        session()->invalidate();
        session()->regenerateToken();
    }
}
