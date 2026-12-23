<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidOfferException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('credits.invalid_offer'));
    }
}
