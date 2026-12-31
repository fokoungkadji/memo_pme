<?php

namespace App\Exceptions;

use RuntimeException;

/** Refus de supprimer, désactiver ou rétrograder le dernier administrateur actif (levée par le modèle User). */
class LastAdminException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('profile.last_admin'));
    }
}
