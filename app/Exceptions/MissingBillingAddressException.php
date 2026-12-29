<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Paiement demandé sans adresse de facturation : l'achat reste en attente.
 */
class MissingBillingAddressException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('credits.billing_address.required'));
    }
}
