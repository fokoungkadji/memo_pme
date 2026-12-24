<?php

namespace App\Enums;

use App\Ai\Exceptions\AiNetworkException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Ai\Exceptions\AiTimeoutException;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Cause d'un échec de l'indexation, enregistrée avec le document.
 *
 * Seule la cause est gardée en base : le détail technique part dans le journal,
 * sans jamais citer le contenu du document. L'utilisateur voit le message simple
 * associé à la cause.
 */
enum IndexingFailure: string
{
    case AiUnavailable = 'ai_unavailable';
    case AiRejected = 'ai_rejected';
    case NoContent = 'no_content';
    case Timeout = 'timeout';
    case Unknown = 'unknown';

    public static function fromException(?Throwable $exception): self
    {
        return match (true) {
            $exception instanceof AiProviderUnavailableException && ($exception->isOutage() || $exception->circuitOpen),
            $exception instanceof AiNetworkException,
            $exception instanceof AiQueueTimeoutException,
            $exception instanceof AiQuotaExceededException,
            $exception instanceof AiTimeoutException => self::AiUnavailable,
            $exception instanceof AiProviderException => self::AiRejected,
            $exception instanceof TimeoutExceededException => self::Timeout,
            default => self::Unknown,
        };
    }

    public function message(): string
    {
        return __('documents.indexing.failures.'.$this->value);
    }
}
