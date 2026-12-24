<?php

namespace App\Ai;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Data\EmbeddingResult;
use App\Ai\Exceptions\AiProviderException;

/**
 * Enveloppe n'importe quel EmbeddingGenerator : journalise chaque erreur une seule fois.
 */
final class ObservedEmbeddingGenerator implements EmbeddingGenerator
{
    public function __construct(
        private readonly EmbeddingGenerator $inner,
        private readonly string $model,
        private readonly AiFailureLogger $logger,
    ) {}

    public function embed(string $text): EmbeddingResult
    {
        return $this->observe(fn (): EmbeddingResult => $this->inner->embed($text));
    }

    public function embedMany(array $texts): EmbeddingResult
    {
        return $this->observe(fn (): EmbeddingResult => $this->inner->embedMany($texts));
    }

    /**
     * @param  callable(): EmbeddingResult  $call
     */
    private function observe(callable $call): EmbeddingResult
    {
        $startedAt = hrtime(true);

        try {
            return $call();
        } catch (AiProviderException $exception) {
            $this->logger->failed($exception, 'embed', $this->model, $startedAt);

            throw $exception;
        }
    }
}
