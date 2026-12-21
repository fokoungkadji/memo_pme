<?php

namespace App\Exceptions;

use RuntimeException;

class LastAdminException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('profile.last_admin'));
    }
}
