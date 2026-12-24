<?php

namespace App\Ai;

use App\Ai\Exceptions\AiInvalidResponseException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\Exceptions\AiTimeoutException;

/**
 * Le seul endroit qui transforme une erreur d'IA en message français pour l'utilisateur
 * (textes dans lang/fr/ai.php). Le message de l'exception, lui, est technique : il ne va
 * que dans les journaux.
 *
 * Ne concerne pas InsufficientCreditsException (crédits épuisés), qui a son propre message.
 * Après une AiStreamInterruptedException, le chat affiche ce message puis le texte déjà
 * reçu (`partialText`), échappé comme toute réponse du modèle.
 */
final class AiErrorMessage
{
    public static function for(AiProviderException $exception): string
    {
        return __('ai.errors.'.match (true) {
            $exception instanceof AiStreamInterruptedException => 'interrupted',
            $exception->isMisconfiguration() => 'misconfigured',
            $exception instanceof AiQueueTimeoutException => 'queue',
            $exception instanceof AiQuotaExceededException => 'busy',
            $exception instanceof AiTimeoutException => 'timeout',
            $exception instanceof AiInvalidResponseException => 'invalid',
            default => 'unavailable',
        });
    }
}
