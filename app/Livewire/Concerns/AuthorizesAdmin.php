<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Composants de l'espace d'administration : le Gate `access-admin` est redemandé à
 * chaque requête (affichage et requêtes Livewire), en plus du middleware `can:` de la
 * route. Un administrateur rétrogradé ou désactivé pendant que la page est ouverte
 * perd aussitôt l'accès.
 *
 * Les actions qui modifient (désactiver, supprimer…) sont limitées par administrateur.
 */
trait AuthorizesAdmin
{
    use LimitsAttempts;

    public const ACTIONS_PER_MINUTE = 30;

    private const ADMIN_ACTION_DECAY_SECONDS = 60;

    public function bootAuthorizesAdmin(): void
    {
        Gate::authorize('access-admin');
    }

    protected function admin(): User
    {
        /** @var User $admin */
        $admin = Auth::user();

        return $admin;
    }

    /**
     * Compte une action de l'administrateur ; refuse au-delà de la limite, avec une erreur
     * sur `$errorField` (par défaut `action` ; le champ d'une fenêtre de confirmation pour
     * que le refus s'y affiche).
     */
    protected function limitAdminAction(string $errorField = 'action'): void
    {
        $limits = [[
            'key' => 'admin-actions:'.$this->admin()->id,
            'max' => self::ACTIONS_PER_MINUTE,
            'decay' => self::ADMIN_ACTION_DECAY_SECONDS,
        ]];

        $this->throwIfTooManyAttempts($limits, $errorField);
        $this->hitLimits($limits);
    }
}
