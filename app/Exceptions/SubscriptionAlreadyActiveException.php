<?php

namespace App\Exceptions;

use RuntimeException;

/** Refus d'un second abonnement tant que le précédent est utilisable. */
class SubscriptionAlreadyActiveException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('credits.subscription_already_active'));
    }
}
