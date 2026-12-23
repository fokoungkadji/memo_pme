<?php

namespace App\Exceptions;

use RuntimeException;

class SubscriptionAlreadyActiveException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('credits.subscription_already_active'));
    }
}
