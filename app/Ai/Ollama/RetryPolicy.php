<?php

namespace App\Ai\Ollama;

use App\Ai\Exceptions\AiProviderException;
use App\Enums\AiRetry;

/**
 * Quand et combien de temps attendre avant de retenter un appel à Ollama. Réglé par
 * config/ai.php (section « retry ») ; la génération et les embeddings ont chacun le leur.
 * Voir docs/ai.md § 4.
 *
 * `$idempotent` : la demande est courte et sans effet de bord (embeddings) : elle peut
 * être retentée pour les erreurs qui ne sont « passagères » que pour elle.
 */
final readonly class RetryPolicy
{
    private const int MILLISECONDS_PER_SECOND = 1000;

    public function __construct(
        public int $maxAttempts,
        public int $baseDelayMs,
        public int $maxDelayMs,
        public bool $idempotent,
    ) {}

    /**
     * @param  'llm'|'embeddings'  $section
     */
    public static function fromConfig(string $section): self
    {
        return new self(
            maxAttempts: max(1, (int) config("ai.{$section}.retry.max_attempts", 1)),
            baseDelayMs: max(1, (int) config("ai.{$section}.retry.base_delay_ms", 500)),
            maxDelayMs: max(1, (int) config("ai.{$section}.retry.max_delay_ms", 2000)),
            idempotent: $section === 'embeddings',
        );
    }

    /**
     * @param  int  $attempt  Nombre d'appels déjà faits (1 après le premier).
     */
    public function allows(AiProviderException $exception, int $attempt): bool
    {
        if ($attempt >= $this->maxAttempts) {
            return false;
        }

        return match ($exception->retry) {
            AiRetry::Transient => true,
            AiRetry::IdempotentOnly => $this->idempotent,
            AiRetry::Never => false,
        };
    }

    /**
     * Attente avant l'appel suivant, en millisecondes : elle double à chaque essai
     * (plafonnée) ; un « Retry-After » du serveur peut l'allonger, dans le même plafond.
     */
    public function delayMs(int $attempt, ?int $retryAfterSeconds = null): int
    {
        $backoff = min($this->maxDelayMs, $this->baseDelayMs * (2 ** max(0, $attempt - 1)));
        $requested = $retryAfterSeconds === null ? 0 : min($this->maxDelayMs, $retryAfterSeconds * self::MILLISECONDS_PER_SECOND);

        return max($backoff, $requested);
    }
}
