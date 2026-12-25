<?php

namespace App\Ai;

use App\Ai\Exceptions\AiConfigurationException;
use App\Enums\AiProvider;
use App\Services\Rag\Answering\RagPromptBuilder;

/**
 * Contrôle des blocs `llm` et `embeddings` de config/ai.php. Chaque bloc est
 * vérifié seul : une erreur dans les embeddings n'empêche pas la génération.
 * Appelé au premier usage de l'IA (AiProviderFactory) et, en production, au
 * démarrage (EnsureSafeProductionConfig). Ne lit jamais la base de données.
 */
final class AiConfiguration
{
    /** Chemins de l'API compatible OpenAI ou de l'API native : l'adresse doit s'arrêter avant. */
    private const string API_PATH = '#/(v1|api)(/|$)#i';

    /**
     * Ce qu'Ollama comprend dans keep_alive : un nombre de secondes (-1 = toujours, 0 = aussitôt),
     * ou une durée Go (« 10m », « 1h30m », « 2.5h », « -1s »).
     */
    private const string KEEP_ALIVE = '/^(-?\d+|-?(\d+(\.\d+)?(ns|us|µs|ms|s|m|h))+)$/u';

    public function textGenerationProvider(): AiProvider
    {
        return $this->checkBlock('llm', 'LLM');
    }

    public function embeddingsProvider(): AiProvider
    {
        $provider = $this->checkBlock('embeddings', 'EMBED');

        if (! is_int(config('ai.embeddings.dim'))) {
            throw AiConfigurationException::missingDimension();
        }

        return $provider;
    }

    /**
     * En production, les deux blocs doivent être complets et viser un vrai fournisseur.
     */
    public function assertProductionReady(): void
    {
        if ($this->textGenerationProvider() === AiProvider::Fake) {
            throw AiConfigurationException::fakeInProduction('LLM_PROVIDER');
        }

        if ($this->embeddingsProvider() === AiProvider::Fake) {
            throw AiConfigurationException::fakeInProduction('EMBED_PROVIDER');
        }
    }

    private function checkBlock(string $block, string $prefix): AiProvider
    {
        $provider = $this->provider((string) config("ai.{$block}.provider"), "{$prefix}_PROVIDER");

        if ($provider->needsServer()) {
            $this->checkBaseUrl((string) config("ai.{$block}.url"), "{$prefix}_API_URL");

            if (trim((string) config("ai.{$block}.model")) === '') {
                throw AiConfigurationException::missingModel("{$prefix}_MODEL");
            }

            $this->checkKeepAlive(config("ai.{$block}.keep_alive"), "{$prefix}_KEEP_ALIVE");

            if ($block === 'llm') {
                $this->checkPromptRoom();
            }
        }

        return $provider;
    }

    private function provider(string $value, string $variable): AiProvider
    {
        if (trim($value) === '') {
            throw AiConfigurationException::emptyProvider($variable);
        }

        return AiProvider::tryFrom($value) ?? throw AiConfigurationException::unknownProvider($variable, $value);
    }

    /**
     * Une valeur qu'Ollama refuserait ferait échouer chaque appel (HTTP 400) : refusée ici, au
     * démarrage en production et par ai:check --quick. Le message ne recopie pas la valeur.
     */
    private function checkKeepAlive(mixed $keepAlive, string $variable): void
    {
        if ($keepAlive === null || $keepAlive === '') {
            return;
        }

        if (! is_string($keepAlive) || preg_match(self::KEEP_ALIVE, $keepAlive) !== 1) {
            throw AiConfigurationException::invalidKeepAlive($variable);
        }
    }

    /**
     * Le prompt (consigne, question la plus longue, un extrait) et la réponse doivent tenir dans
     * num_ctx : sinon Ollama coupe le début du prompt, la consigne, sans aucune erreur.
     */
    private function checkPromptRoom(): void
    {
        $contextTokens = (int) config('ai.llm.context_tokens');
        $maxTokens = (int) config('ai.llm.max_tokens');
        $needed = RagPromptBuilder::minimumPromptTokens((int) config('ai.questions.max_characters'));

        if (RagPromptBuilder::budgetFor($contextTokens, $maxTokens) < $needed) {
            throw AiConfigurationException::contextTooSmall($contextTokens, $maxTokens, $needed);
        }
    }

    private function checkBaseUrl(string $url, string $variable): void
    {
        if (trim($url) === '') {
            throw AiConfigurationException::missingUrl($variable);
        }

        $parts = parse_url($url);

        if ($parts === false || ! in_array($parts['scheme'] ?? null, ['http', 'https'], true) || empty($parts['host'])) {
            throw AiConfigurationException::urlNotHttp($variable);
        }

        if (preg_match(self::API_PATH, $parts['path'] ?? '') === 1) {
            throw AiConfigurationException::urlWithApiPath($variable);
        }
    }
}
