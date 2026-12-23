<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Plus aucune requête disponible (gratuite, abonnement ou crédit). La tâche 20 la
 * transforme en message qui invite à acheter des crédits.
 */
class InsufficientCreditsException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('credits.insufficient'));
    }
}
