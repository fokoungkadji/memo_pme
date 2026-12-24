<?php

namespace App\Ai\Exceptions;

use App\Enums\AiRetry;

/**
 * Quota dépassé ou serveur surchargé (HTTP 429, file d'attente d'Ollama pleine).
 */
final class AiQuotaExceededException extends AiProviderException
{
    public static function busy(string $provider, int $status, ?int $retryAfterSeconds = null, ?string $providerError = null): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » est surchargé ou son quota est dépassé (HTTP {$status}).",
            $provider,
            $status,
            AiRetry::Transient,
            $providerError,
            $retryAfterSeconds,
        );
    }

    public function kind(): string
    {
        return 'quota_exceeded';
    }
}
