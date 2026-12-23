<?php

namespace App\Ai;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Exceptions\AiConfigurationException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Ai\Testing\FakeTextGenerator;
use App\Enums\AiProvider;

/**
 * Seul endroit qui connaît les fournisseurs : construit l'implémentation choisie
 * par LLM_PROVIDER et EMBED_PROVIDER. AppServiceProvider lie les contrats à ces
 * méthodes ; le code métier ne demande que TextGenerator ou EmbeddingGenerator.
 */
final class AiProviderFactory
{
    public function __construct(
        private readonly AiConfiguration $configuration,
        private readonly VectorColumnDimension $vectorColumn,
    ) {}

    public function textGenerator(): TextGenerator
    {
        return match ($this->configuration->textGenerationProvider()) {
            AiProvider::Fake => new FakeTextGenerator(model: $this->model('ai.llm.model', FakeTextGenerator::DEFAULT_MODEL)),
            AiProvider::Ollama => throw AiConfigurationException::adapterNotAvailable(AiProvider::Ollama, 'LLM_PROVIDER'),
        };
    }

    public function embeddingGenerator(): EmbeddingGenerator
    {
        $provider = $this->configuration->embeddingsProvider();
        $dimensions = (int) config('ai.embeddings.dim');
        $this->vectorColumn->assertMatches($dimensions);

        return match ($provider) {
            AiProvider::Fake => new FakeEmbeddingGenerator($dimensions, $this->model('ai.embeddings.model', FakeEmbeddingGenerator::DEFAULT_MODEL)),
            AiProvider::Ollama => throw AiConfigurationException::adapterNotAvailable(AiProvider::Ollama, 'EMBED_PROVIDER'),
        };
    }

    private function model(string $key, string $default): string
    {
        $model = trim((string) config($key));

        return $model === '' ? $default : $model;
    }
}
