<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Le compte a déjà une question en cours (double clic, deuxième onglet) : rien n'a été consommé.
 */
class QuestionAlreadyInProgressException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('assistant.errors.in_progress'));
    }
}
