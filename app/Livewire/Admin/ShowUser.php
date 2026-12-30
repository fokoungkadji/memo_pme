<?php

namespace App\Livewire\Admin;

use App\Exceptions\LastAdminException;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\ActivityLog;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AccountStatusService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Fiche d'un compte : informations, nombre de documents, crédits, dernières actions du
 * journal ; désactivation, réactivation et suppression (confirmée par la saisie de
 * l'email du compte).
 *
 * L'identifiant est verrouillé et le compte rechargé à chaque requête ; chaque action
 * redemande son droit à la UserPolicy (jamais sur son propre compte).
 */
#[Layout('components.layouts.app')]
class ShowUser extends Component
{
    use AuthorizesAdmin;

    public const RECENT_LOGS = 20;

    #[Locked]
    public int $userId;

    public string $confirmationEmail = '';

    #[Locked]
    public ?string $notice = null;

    /**
     * Numéro du dernier message : clé de son encadré, recréé à chaque action pour que
     * le focus y revienne (Alpine ne relance pas init() sur un élément gardé).
     */
    #[Locked]
    public int $noticeCount = 0;

    public function mount(int $user): void
    {
        $this->userId = $user;
        $this->authorize('view', $this->account());
    }

    public function deactivate(AccountStatusService $accountStatus): void
    {
        $account = $this->account();
        $this->authorize('deactivate', $account);
        $this->limitAdminAction();

        try {
            $changed = $accountStatus->deactivate($account, $this->admin());
        } catch (LastAdminException $exception) {
            $this->addError('action', $exception->getMessage());

            return;
        }

        $this->notice = $changed ? __('admin.user_deactivated') : __('admin.user_already_in_state');
        $this->noticeCount++;
    }

    public function reactivate(AccountStatusService $accountStatus): void
    {
        $account = $this->account();
        $this->authorize('reactivate', $account);
        $this->limitAdminAction();

        $changed = $accountStatus->reactivate($account, $this->admin());

        $this->notice = $changed ? __('admin.user_reactivated') : __('admin.user_already_in_state');
        $this->noticeCount++;
    }

    /**
     * Fenêtre de suppression annulée : le champ et son erreur sont effacés.
     */
    public function cancelDeletion(): void
    {
        $this->reset('confirmationEmail');
        $this->resetValidation();
    }

    /**
     * Supprime le compte, ses documents et leurs fichiers ; le journal est gardé
     * (`user_id` à null). L'email du compte doit être recopié pour confirmer.
     */
    public function deleteAccount(AccountDeletionService $accountDeletion): void
    {
        $account = $this->account();
        $this->authorize('delete', $account);
        // Refus affiché dans la fenêtre de confirmation, sous le champ de l'email.
        $this->limitAdminAction('confirmationEmail');

        $typedEmail = mb_strtolower(trim(mb_substr($this->confirmationEmail, 0, User::EMAIL_MAX_LENGTH)));
        $this->reset('confirmationEmail');

        if ($typedEmail === '') {
            $this->refuseDeletion(__('validation.required', ['attribute' => __('validation.attributes.confirmationEmail')]));

            return;
        }

        if ($typedEmail !== mb_strtolower($account->email)) {
            $this->refuseDeletion(__('admin.email_mismatch'));

            return;
        }

        try {
            $accountDeletion->delete($account, $this->admin());
        } catch (LastAdminException $exception) {
            $this->refuseDeletion($exception->getMessage());

            return;
        }

        session()->flash('status', __('admin.user_deleted', ['name' => $account->name]));
        $this->redirectRoute('admin.users.index');

        // Le compte n'existe plus : la vue ne doit pas être recalculée.
        $this->skipRender();
    }

    public function render(): View
    {
        $account = $this->account();

        return view('livewire.admin.show-user', [
            'account' => $account,
            'recentLogs' => $this->recentLogs($account),
            'subscription' => Subscription::query()->usable()->where('user_id', $account->id)->first(),
            'isOwnAccount' => $account->is($this->admin()),
        ])->title($account->name);
    }

    /**
     * Refus affiché sous le champ de la fenêtre de confirmation ; l'événement demande à la
     * fenêtre (Alpine `adminDeleteAccount`) de rendre le focus au champ, perdu au rafraîchissement.
     */
    private function refuseDeletion(string $message): void
    {
        $this->addError('confirmationEmail', $message);
        $this->dispatch('admin-delete-refused');
    }

    /**
     * Recharge le compte à chaque requête (seul l'identifiant verrouillé vient du navigateur).
     */
    private function account(): User
    {
        return User::query()->withCount(['documents', 'purchases'])->findOrFail($this->userId);
    }

    /**
     * @return Collection<int, ActivityLog>
     */
    private function recentLogs(User $account): Collection
    {
        return $account->activityLogs()
            ->latest('created_at')
            ->latest('id')
            ->limit(self::RECENT_LOGS)
            ->get();
    }
}
