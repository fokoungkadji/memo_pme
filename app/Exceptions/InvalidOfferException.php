<?php

namespace App\Exceptions;

use RuntimeException;

/** Offre demandée absente du catalogue de `config/billing.php`. */
class InvalidOfferException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('credits.invalid_offer'));
    }
}
