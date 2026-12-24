<?php

namespace App\Exceptions;

use App\Support\Duration;
use RuntimeException;

/**
 * Limite de questions par minute atteinte (`ai.questions.per_minute`) : rien n'a été consommé.
 */
class TooManyQuestionsException extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct(__('assistant.errors.too_many', ['delay' => Duration::format($retryAfterSeconds)]));
    }
}
