<?php

namespace App\Console\Commands\Concerns;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Argument `user` des commandes de démonstration : un compte existant, actif, à l'email validé,
 * et jamais un administrateur.
 */
trait SelectsDemoAccount
{
    /**
     * @return User|null null si le compte est refusé (l'erreur est déjà affichée)
     */
    protected function demoAccount(): ?User
    {
        $identifier = (string) $this->argument('user');
        // 18 chiffres au plus : au-delà, l'entier déborde (même limite que les routes).
        $account = preg_match('/^[1-9][0-9]{0,17}$/', $identifier) === 1 ? User::query()->find((int) $identifier) : null;

        $refusal = match (true) {
            $account === null => 'Aucun compte ne porte ce numéro.',
            $account->role === UserRole::Admin => 'Un compte administrateur ne sert pas de compte de démonstration.',
            ! $account->is_active => 'Ce compte est désactivé.',
            ! $account->hasVerifiedEmail() => 'Ce compte n’a pas validé son adresse email.',
            default => null,
        };

        if ($refusal !== null) {
            $this->error($refusal);

            return null;
        }

        return $account;
    }
}
