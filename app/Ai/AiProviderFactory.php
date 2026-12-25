<?php

namespace App\Ai;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Ollama\OllamaClient;
use App\Ai\Ollama\OllamaEmbeddingGenerator;
use App\Ai\Ollama\OllamaTextGenerator;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Ai\Testing\FakeTextGenerator;
use App\Enums\AiProvider;

/**
 * Seul endroit qui connaît les fournisseurs : construit l'implémentation choisie
 * par LLM_PROVIDER et EMBED_PROVIDER. AppServiceProvider lie les contrats à ces
 * méthodes ; le code métier ne demande que TextGenerator ou EmbeddingGenerator.
 * Les adaptateurs réels sont enveloppés (journal des erreurs, texte partiel d'un flux
 * interrompu) ; les faux fournisseurs de test ne le sont pas.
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
            AiProvider::Ollama => new ObservedTextGenerator(
                new OllamaTextGenerator(
                    OllamaClient::fromConfig('llm'),
                    $this->model('ai.llm.model'),
                    $this->keepAlive('ai.llm.keep_alive'),
                    (int) config('ai.llm.context_tokens'),
                ),
                $this->model('ai.llm.model'),
                new AiFailureLogger,
            ),
        };
    }

    public function embeddingGenerator(): EmbeddingGenerator
    {
        $provider = $this->configuration->embeddingsProvider();
        $dimensions = (int) config('ai.embeddings.dim');
        $this->vectorColumn->assertMatches($dimensions);

        return match ($provider) {
            AiProvider::Fake => new FakeEmbeddingGenerator($dimensions, $this->model('ai.embeddings.model', FakeEmbeddingGenerator::DEFAULT_MODEL)),
            AiProvider::Ollama => new ObservedEmbeddingGenerator(
                new OllamaEmbeddingGenerator(
                    OllamaClient::fromConfig('embeddings'),
                    $this->model('ai.embeddings.model'),
                    $dimensions,
                    (int) config('ai.embeddings.batch_size'),
                    $this->keepAlive('ai.embeddings.keep_alive'),
                ),
                $this->model('ai.embeddings.model'),
                new AiFailureLogger,
            ),
        };
    }

    /**
     * Le modèle configuré ; vide, $default (seul le faux fournisseur en a un :
     * pour Ollama, AiConfiguration refuse déjà un modèle vide).
     */
    private function model(string $key, string $default = ''): string
    {
        $model = trim((string) config($key));

        return $model === '' ? $default : $model;
    }

    private function keepAlive(string $key): ?string
    {
        $keepAlive = config($key);

        return is_string($keepAlive) && $keepAlive !== '' ? $keepAlive : null;
    }
}
