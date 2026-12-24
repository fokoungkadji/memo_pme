<?php

namespace App\Ai;

use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Exceptions\AiQuotaExceededException;
use Illuminate\Support\Facades\Log;

/**
 * Écrit dans les journaux Laravel une ligne par appel à l'IA qui a échoué, avec ce qui
 * aide à comprendre : fournisseur, modèle, type d'erreur, code HTTP, nombre d'essais,
 * durée, moment (avant ou pendant la réponse).
 *
 * N'écrit jamais le prompt, le contenu des documents, le texte déjà reçu (seulement sa
 * longueur) ni la clé. Le champ « error » du serveur (`provider_error`) est déjà filtré
 * et tronqué par OllamaClient.
 */
final class AiFailureLogger
{
    private const int NANOSECONDS_PER_MILLISECOND = 1_000_000;

    /**
     * @param  string  $operation  « chat », « stream » ou « embed »
     * @param  int  $startedAt  Départ de l'appel, en nanosecondes (hrtime).
     * @param  int  $partialCharacters  Nombre de caractères déjà reçus quand l'erreur est arrivée.
     */
    public function failed(AiProviderException $exception, string $operation, string $model, int $startedAt, int $partialCharacters = 0): void
    {
        if ($exception instanceof AiProviderUnavailableException && $exception->circuitOpen) {
            return;
        }

        $context = [
            'provider' => $exception->provider,
            'model' => $model,
            'operation' => $operation,
            'error' => $exception->kind(),
            'status' => $exception->status,
            'attempts' => $exception->attempts,
            'duration_ms' => intdiv(max(0, hrtime(true) - $startedAt), self::NANOSECONDS_PER_MILLISECOND),
            'phase' => $partialCharacters > 0 ? 'during_response' : 'before_response',
        ];

        if ($exception->providerError !== null) {
            $context['provider_error'] = $exception->providerError;
        }

        if ($partialCharacters > 0) {
            $context['partial_characters'] = $partialCharacters;
        }

        $busy = $exception instanceof AiQuotaExceededException || $exception instanceof AiQueueTimeoutException;
        Log::log($busy ? 'warning' : 'error', 'Appel à l’IA échoué.', $context);
    }
}
