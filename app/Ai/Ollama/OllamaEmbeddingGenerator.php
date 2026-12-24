<?php

namespace App\Ai\Ollama;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Data\EmbeddingResult;
use App\Ai\Exceptions\AiProviderException;
use InvalidArgumentException;

/**
 * Embeddings par Ollama (POST /api/embed), par lots de `batch_size` textes.
 * Les vecteurs reviennent dans l'ordre des textes ; chacun doit avoir EMBED_DIM
 * dimensions (la colonne VECTOR est comparée par AiProviderFactory avant).
 */
final class OllamaEmbeddingGenerator implements EmbeddingGenerator
{
    private const string PATH = '/api/embed';

    public function __construct(
        private readonly OllamaClient $client,
        private readonly string $model,
        private readonly int $dimensions,
        private readonly int $batchSize,
        private readonly ?string $keepAlive = null,
    ) {
        if ($dimensions < 1 || $batchSize < 1) {
            throw new InvalidArgumentException('La dimension des vecteurs et la taille des lots valent au moins 1.');
        }
    }

    public function embed(string $text): EmbeddingResult
    {
        return $this->embedMany([$text]);
    }

    public function embedMany(array $texts): EmbeddingResult
    {
        if ($texts === []) {
            throw new InvalidArgumentException('Il faut au moins un texte pour calculer des embeddings.');
        }

        $vectors = [];
        $inputTokens = null;
        $durationMs = 0;

        foreach (array_chunk($texts, $this->batchSize) as $batch) {
            $startedAt = hrtime(true);
            $data = $this->client->postJson(self::PATH, ['model' => $this->model, 'input' => $batch] + OllamaPayload::keepAlive($this->keepAlive));

            OllamaPayload::assertNoError($data);
            array_push($vectors, ...$this->vectors($data, count($batch)));

            $tokens = OllamaPayload::counter($data, 'prompt_eval_count');
            $inputTokens = $tokens === null ? $inputTokens : ($inputTokens ?? 0) + $tokens;
            $durationMs += OllamaPayload::durationMs($data, $startedAt);
        }

        return new EmbeddingResult($vectors, $this->model, $inputTokens, $durationMs);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<list<float>>
     */
    private function vectors(array $data, int $expectedCount): array
    {
        $embeddings = $data['embeddings'] ?? null;

        if (! is_array($embeddings) || ! array_is_list($embeddings)) {
            throw AiProviderException::missingField(OllamaClient::PROVIDER, 'embeddings');
        }

        if (count($embeddings) !== $expectedCount) {
            throw AiProviderException::vectorCountMismatch(OllamaClient::PROVIDER, $expectedCount, count($embeddings));
        }

        return array_map($this->vector(...), $embeddings);
    }

    /**
     * @return list<float>
     */
    private function vector(mixed $embedding): array
    {
        if (! is_array($embedding) || ! array_is_list($embedding)) {
            throw AiProviderException::missingField(OllamaClient::PROVIDER, 'embeddings');
        }

        if (count($embedding) !== $this->dimensions) {
            throw AiProviderException::wrongDimension(OllamaClient::PROVIDER, $this->dimensions, count($embedding));
        }

        return array_map(function (mixed $value): float {
            if (! is_int($value) && ! is_float($value)) {
                throw AiProviderException::missingField(OllamaClient::PROVIDER, 'embeddings');
            }

            return (float) $value;
        }, $embedding);
    }
}
