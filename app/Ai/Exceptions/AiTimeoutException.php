<?php

namespace App\Ai\Exceptions;

use App\Enums\AiRetry;
use Throwable;

/**
 * Délai dépassé : connexion, silence trop long ou durée totale.
 * Un délai de génération n'est jamais retenté : l'utilisateur attendrait plusieurs fois.
 */
final class AiTimeoutException extends AiProviderException
{
    public static function connecting(string $provider, ?Throwable $previous = null): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » n’a pas accepté la connexion à temps.",
            $provider,
            retry: AiRetry::IdempotentOnly,
            previous: $previous,
        );
    }

    public static function waitingForResponse(string $provider, ?Throwable $previous = null): self
    {
        return new self("Le serveur d’IA « {$provider} » est resté muet trop longtemps.", $provider, previous: $previous);
    }

    public static function totalDurationExceeded(string $provider): self
    {
        return new self("La réponse du serveur d’IA « {$provider} » a dépassé la durée totale autorisée.", $provider);
    }

    public function kind(): string
    {
        return 'timeout';
    }
}
