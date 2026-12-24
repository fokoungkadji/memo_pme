<?php

namespace App\Ai\Ollama;

use App\Ai\Exceptions\AiProviderException;

/**
 * Modèles d'Ollama, pour les diagnostics : installés (/api/tags ; un modèle absent fait
 * échouer toute demande en 404) et déjà en mémoire (/api/ps ; un modèle déjà chargé répond
 * en quelques secondes, un modèle à charger en demande dix de plus).
 */
final readonly class OllamaLoadedModels
{
    private const string DEFAULT_TAG = ':latest';

    public function __construct(private OllamaClient $client) {}

    /**
     * @throws AiProviderException si Ollama ne répond pas ou répond mal
     */
    public function isLoaded(string $model): bool
    {
        return $this->isListed('/api/ps', $model);
    }

    /**
     * @throws AiProviderException si Ollama ne répond pas ou répond mal
     */
    public function isInstalled(string $model): bool
    {
        return $this->isListed('/api/tags', $model);
    }

    private function isListed(string $path, string $model): bool
    {
        $wanted = $this->withTag($model);
        $models = $this->client->getJson($path)['models'] ?? [];

        foreach (is_array($models) ? $models : [] as $loaded) {
            if (! is_array($loaded)) {
                continue;
            }

            foreach (['name', 'model'] as $field) {
                if (is_string($loaded[$field] ?? null) && $this->withTag($loaded[$field]) === $wanted) {
                    return true;
                }
            }
        }

        return false;
    }

    private function withTag(string $model): string
    {
        return str_contains($model, ':') ? $model : $model.self::DEFAULT_TAG;
    }
}
