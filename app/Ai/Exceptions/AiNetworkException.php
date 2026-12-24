<?php

namespace App\Ai\Exceptions;

use App\Enums\AiRetry;
use Throwable;

/**
 * Erreur réseau : coupure en cours de route, problème DNS ou SSL.
 */
final class AiNetworkException extends AiProviderException
{
    public static function failed(string $provider, ?Throwable $previous = null): self
    {
        return new self(
            "La liaison avec le serveur d’IA « {$provider} » a échoué (réseau, DNS ou SSL).",
            $provider,
            retry: AiRetry::IdempotentOnly,
            previous: $previous,
        );
    }

    /**
     * Coupure après le début de la réponse : trop tard pour une nouvelle tentative.
     */
    public static function dropped(string $provider, ?Throwable $previous = null): self
    {
        return new self("La liaison avec le serveur d’IA « {$provider} » a été coupée pendant la réponse.", $provider, previous: $previous);
    }

    public static function incompleteStream(string $provider): self
    {
        return new self("La réponse du serveur d’IA « {$provider} » s’est arrêtée avant la fin.", $provider);
    }

    public function kind(): string
    {
        return 'network';
    }
}
