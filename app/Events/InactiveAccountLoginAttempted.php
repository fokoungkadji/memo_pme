<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Bon mot de passe sur un compte désactivé : la connexion est refusée
 * (l'écran n'indique l'état du compte qu'avec le bon mot de passe) et l'essai est tracé.
 */
class InactiveAccountLoginAttempted
{
    use Dispatchable;

    public function __construct(public User $user) {}
}
