<?php

namespace App\Services\TextExtraction;

use App\Enums\ExtractionFailure;
use RuntimeException;
use Throwable;

/**
 * Échec prévu de l'extraction : la cause est montrée à l'utilisateur (message
 * simple), le message et l'exception d'origine ne vont que dans le journal.
 */
class ExtractionException extends RuntimeException
{
    public function __construct(
        public readonly ExtractionFailure $failure,
        string $message = '',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : $failure->value, 0, $previous);
    }
}
