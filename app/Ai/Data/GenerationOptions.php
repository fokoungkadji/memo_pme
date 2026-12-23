<?php

namespace App\Ai\Data;

use InvalidArgumentException;

/**
 * Réglages d'une génération. Les valeurs par défaut viennent de config/ai.php
 * (`fromConfig()`) ; les méthodes `with…()` renvoient une copie modifiée.
 */
final readonly class GenerationOptions
{
    public const float MAX_TEMPERATURE = 2.0;

    /**
     * @param  list<string>  $stop  Textes qui arrêtent la génération.
     */
    public function __construct(
        public float $temperature,
        public int $maxTokens,
        public array $stop = [],
    ) {
        if ($temperature < 0 || $temperature > self::MAX_TEMPERATURE) {
            throw new InvalidArgumentException('La température doit être comprise entre 0 et 2.');
        }

        if ($maxTokens < 1) {
            throw new InvalidArgumentException('Le nombre maximal de tokens doit être au moins 1.');
        }

        foreach ($stop as $word) {
            if ($word === '') {
                throw new InvalidArgumentException('Un mot d\'arrêt ne peut pas être vide.');
            }
        }
    }

    /**
     * Réglages de config/ai.php (LLM_TEMPERATURE, LLM_MAX_TOKENS).
     */
    public static function fromConfig(): self
    {
        return new self(
            temperature: (float) config('ai.llm.temperature'),
            maxTokens: (int) config('ai.llm.max_tokens'),
        );
    }

    public function withTemperature(float $temperature): self
    {
        return new self($temperature, $this->maxTokens, $this->stop);
    }

    public function withMaxTokens(int $maxTokens): self
    {
        return new self($this->temperature, $maxTokens, $this->stop);
    }

    /**
     * @param  list<string>  $stop
     */
    public function withStop(array $stop): self
    {
        return new self($this->temperature, $this->maxTokens, $stop);
    }
}
