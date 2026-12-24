<?php

namespace App\Ai\Exceptions;

use App\Enums\AiRetry;
use Throwable;

/**
 * Fournisseur indisponible : connexion refusée, erreur serveur (5xx), modèle introuvable,
 * accès refusé, ou disjoncteur ouvert (aucun appel n'est fait).
 *
 * `$outage` : le serveur semble en panne (et non mal configuré) ; seules ces erreurs
 * comptent pour le disjoncteur. `$misconfigured` : modèle introuvable, 401 ou 403,
 * une erreur de configuration (voir AiProviderException::isMisconfiguration()).
 */
final class AiProviderUnavailableException extends AiProviderException
{
    private const array ACCESS_DENIED_STATUSES = [401, 403];

    private function __construct(
        string $message,
        string $provider,
        ?int $status = null,
        AiRetry $retry = AiRetry::Never,
        ?string $providerError = null,
        ?int $retryAfterSeconds = null,
        ?Throwable $previous = null,
        public readonly bool $outage = false,
        public readonly bool $circuitOpen = false,
        public readonly bool $misconfigured = false,
    ) {
        parent::__construct($message, $provider, $status, $retry, $providerError, $retryAfterSeconds, $previous);
    }

    public static function connectionRefused(string $provider, ?Throwable $previous = null): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » refuse la connexion.",
            $provider,
            retry: AiRetry::Transient,
            previous: $previous,
            outage: true,
        );
    }

    /**
     * Un 503 est passager (modèle en chargement) ; les autres 5xx ne sont retentés
     * que pour une demande courte.
     */
    public static function serverError(string $provider, int $status, ?int $retryAfterSeconds = null, ?string $providerError = null): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » a répondu par une erreur HTTP {$status}.",
            $provider,
            $status,
            $status === 503 ? AiRetry::Transient : AiRetry::IdempotentOnly,
            $providerError,
            $retryAfterSeconds,
            outage: true,
        );
    }

    public static function modelNotFound(string $provider, ?string $providerError = null): self
    {
        return new self(
            "Le modèle demandé au serveur d’IA « {$provider} » est introuvable (HTTP 404).",
            $provider,
            404,
            providerError: $providerError,
            misconfigured: true,
        );
    }

    /**
     * Demande refusée (401, 403, 400…) : la configuration est fausse, réessayer ne sert à rien.
     */
    public static function rejected(string $provider, int $status, ?string $providerError = null): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » a refusé la demande (HTTP {$status}).",
            $provider,
            $status,
            providerError: $providerError,
            misconfigured: in_array($status, self::ACCESS_DENIED_STATUSES, true),
        );
    }

    /**
     * Erreur signalée par le serveur dans une réponse en 200 (champ « error »).
     */
    public static function reportedError(string $provider, ?string $providerError = null): self
    {
        return new self("Le serveur d’IA « {$provider} » a signalé une erreur pendant la réponse.", $provider, providerError: $providerError);
    }

    public static function circuitOpen(string $provider): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » est mis de côté un instant : plusieurs appels ont échoué.",
            $provider,
            circuitOpen: true,
        );
    }

    public function isOutage(): bool
    {
        return $this->outage;
    }

    public function isMisconfiguration(): bool
    {
        return $this->misconfigured;
    }

    public function kind(): string
    {
        return 'unavailable';
    }
}
