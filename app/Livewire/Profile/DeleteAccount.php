<?php

namespace App\Livewire\Profile;

use App\Enums\ActivityAction;
use App\Exceptions\LastAdminException;
use App\Livewire\Concerns\ConfirmsCurrentPassword;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

class DeleteAccount extends Component
{
    use ConfirmsCurrentPassword;

    public string $password = '';

    /**
     * Supprime le compte de l'utilisateur connecté après confirmation par mot
     * de passe. Les documents, conversations et messages disparaissent par
     * cascade en base ; les fichiers stockés sont supprimés ici.
     *
     * La ligne de journal `account.deleted` (sans donnée personnelle) est écrite avant la
     * suppression, pour garder l'IP : `user_id` passe à null ensuite. Elle est écrite hors de
     * la transaction, car `ActivityLogger` avale ses erreurs et masquerait un interblocage que
     * la transaction doit pouvoir rejouer ; elle est retirée si la suppression est refusée.
     */
    public function delete(ActivityLogger $activityLogger): void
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

        $deletionLog = $activityLogger->record(ActivityAction::AccountDeleted, $user);

        try {
            $filePaths = $this->deleteUser($user);
        } catch (LastAdminException $exception) {
            $deletionLog?->delete();
            $this->announceFailedAttempt();
            $this->addError('password', $exception->getMessage());

            return;
        }

        $this->deleteStoredFiles($filePaths);
        $this->endSession($user);

        $this->redirect('/');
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
     * Supprime l'utilisateur dans une transaction ; le modèle refuse de
     * supprimer le dernier administrateur actif (`LastAdminException`).
     * Jusqu'à 3 essais : deux administrateurs qui se suppriment en même temps
     * peuvent provoquer un interblocage (deadlock), qu'un nouvel essai résout.
     *
     * @return list<string> chemins des fichiers des documents supprimés
     *
     * @throws LastAdminException
     */
    private function deleteUser(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            /** @var list<string> $filePaths */
            $filePaths = $user->documents()->pluck('file_path')->all();
            $user->delete();

            return $filePaths;
        }, 3);
    }

    /**
     * Une panne de stockage ne doit pas laisser une session ouverte sur un
     * compte supprimé : l'erreur est journalisée et les fichiers restent à nettoyer.
     *
     * @param  list<string>  $filePaths
     */
    private function deleteStoredFiles(array $filePaths): void
    {
        try {
            Storage::delete($filePaths);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Ferme la session de l'utilisateur supprimé. Le jeton « se souvenir de
     * moi » est vidé d'abord : sinon la déconnexion sauvegarderait l'utilisateur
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
