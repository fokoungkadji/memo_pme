<?php

namespace App\Policies;

use App\Models\User;

/**
 * Droits de l'espace d'administration sur les comptes (cahier des charges, section 14).
 *
 * Seul un administrateur actif consulte, désactive, réactive ou supprime un compte,
 * et jamais le sien : il pourrait sinon s'enfermer dehors. Le dernier administrateur
 * actif est en plus protégé par le modèle (`LastAdminException`).
 */
class UserPolicy
{
    /**
     * Un compte désactivé n'a aucun droit (même règle que DocumentPolicy).
     */
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return $user->isActiveAdmin();
    }

    public function view(User $user, User $account): bool
    {
        return $user->isActiveAdmin();
    }

    public function deactivate(User $user, User $account): bool
    {
        return $this->managesAnotherAccount($user, $account) && $account->is_active;
    }

    public function reactivate(User $user, User $account): bool
    {
        return $this->managesAnotherAccount($user, $account) && ! $account->is_active;
    }

    public function delete(User $user, User $account): bool
    {
        return $this->managesAnotherAccount($user, $account);
    }

    private function managesAnotherAccount(User $user, User $account): bool
    {
        return $user->isActiveAdmin() && ! $user->is($account);
    }
}
