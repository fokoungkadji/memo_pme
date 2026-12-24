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
    /**
     * @param  bool  $connecting  Le délai est celui de la connexion : le serveur ne répond pas du tout.
     */
    private function __construct(
        string $message,
        string $provider,
        AiRetry $retry = AiRetry::Never,
        ?Throwable $previous = null,
        private readonly bool $connecting = false,
    ) {
        parent::__construct($message, $provider, retry: $retry, previous: $previous);
    }

    public static function connecting(string $provider, ?Throwable $previous = null): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » n’a pas accepté la connexion à temps.",
            $provider,
            AiRetry::IdempotentOnly,
            $previous,
            connecting: true,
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

    /**
     * Seul un délai de connexion est une panne : une réponse trop lente est de la charge.
     */
    public function isOutage(): bool
    {
        return $this->connecting;
    }

    public function kind(): string
    {
        return 'timeout';
    }
}
