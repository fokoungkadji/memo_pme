<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ferme toutes les sessions d'un compte depuis une autre session (celle d'un
 * administrateur) : désactivation ou suppression du compte.
 *
 * Les sessions web en base et les jetons de l'API sont supprimés tout de suite. Le
 * middleware `active` (persistant pour Livewire) reste le filet de sécurité pour une
 * session tenue par un autre pilote de session.
 */
class AccountSessions
{
    public function endAll(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table'))
                ->where('user_id', $user->getKey())
                ->delete();
        }

        $user->tokens()->delete();
    }
}
