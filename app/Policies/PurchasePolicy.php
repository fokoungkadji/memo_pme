<?php

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;

/**
 * Droits sur les achats : chacun ne voit et ne règle que les siens, administrateur
 * compris (la liste de tous les achats est dans l'espace d'administration, protégé
 * par `can:access-admin`). Les pages `/credits` chargent en plus chaque achat par la
 * relation de l'utilisateur (`$user->purchases()->findOrFail()`) : l'achat d'un autre
 * donne une 404, identique à celle d'un achat inexistant.
 */
class PurchasePolicy
{
    /**
     * Un compte désactivé n'a aucun droit (même règle que DocumentPolicy).
     */
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $this->owns($user, $purchase);
    }

    /**
     * Régler (simuler le paiement) ou abandonner un achat.
     */
    public function pay(User $user, Purchase $purchase): bool
    {
        return $this->owns($user, $purchase);
    }

    private function owns(User $user, Purchase $purchase): bool
    {
        return $purchase->user_id !== null && $purchase->user_id === $user->id;
    }
}
