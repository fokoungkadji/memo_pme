<?php

namespace Tests\Feature\Ai;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\ChatMessage;
use App\Ai\Exceptions\AiConfigurationException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\ObservedEmbeddingGenerator;
use App\Ai\ObservedTextGenerator;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Ai\Testing\FakeTextGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiProviderFactoryTest extends TestCase
{
    private const string KEEP_ALIVE_MESSAGE = 'LLM_KEEP_ALIVE n’est pas une durée comprise par Ollama : écrire par exemple 10m, 1h30m, -1 (toujours) ou 0 (décharger aussitôt), ou laisser vide.';

    use RefreshDatabase;

    public function test_the_fake_provider_gives_the_fake_text_generator(): void
    {
        $generator = app(TextGenerator::class);

        $this->assertInstanceOf(FakeTextGenerator::class, $generator);
        $this->assertSame('fake-llm', $generator->generate([ChatMessage::user('Bonjour')])->model);
    }

    public function test_the_fake_provider_gives_the_fake_embedding_generator(): void
    {
        $generator = app(EmbeddingGenerator::class);

        $this->assertInstanceOf(FakeEmbeddingGenerator::class, $generator);
        $this->assertSame(768, $generator->embed('Bonjour')->dimensions());
    }

    public function test_the_same_generator_is_kept_during_a_request(): void
    {
        $this->assertSame(app(TextGenerator::class), app(TextGenerator::class));
        $this->assertSame(app(EmbeddingGenerator::class), app(EmbeddingGenerator::class));
    }

    public function test_generation_and_embeddings_are_configured_separately(): void
    {
        Config::set('ai.embeddings.provider', 'inconnu');

        $this->assertInstanceOf(FakeTextGenerator::class, app(TextGenerator::class));

        $this->expectException(AiConfigurationException::class);
        app(EmbeddingGenerator::class);
    }

    public function test_ollama_gives_an_observed_text_generator(): void
    {
        $this->useOllamaForGeneration();

        $this->assertInstanceOf(ObservedTextGenerator::class, app(TextGenerator::class));
    }

    public function test_the_ollama_text_generator_uses_the_configured_server_and_model(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['model' => 'llama3.2', 'message' => ['content' => 'Bonjour.'], 'done' => true])]);
        $this->useOllamaForGeneration();
        Config::set('ai.llm.url', 'https://ia.example.com/');

        app(TextGenerator::class)->generate([ChatMessage::user('Bonjour')]);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://ia.example.com/api/chat'
            && $request['model'] === 'llama3.2');
    }

    public function test_ollama_gives_an_observed_embedding_generator(): void
    {
        $this->useOllamaForEmbeddings();

        $this->assertInstanceOf(ObservedEmbeddingGenerator::class, app(EmbeddingGenerator::class));
    }

    public function test_the_ollama_embedding_generator_checks_the_configured_dimension(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['model' => 'nomic-embed-text', 'embeddings' => [array_fill(0, 767, 0.1)]])]);
        $this->useOllamaForEmbeddings();

        $this->expectException(AiProviderException::class);
        $this->expectExceptionMessage('767 dimensions au lieu de 768');

        app(EmbeddingGenerator::class)->embed('Bonjour');
    }

    public function test_ollama_embeddings_are_refused_when_the_vector_column_does_not_match(): void
    {
        $this->useOllamaForEmbeddings();
        Config::set('ai.embeddings.dim', 1024);

        $this->expectException(AiConfigurationException::class);
        $this->expectExceptionMessage('EMBED_DIM=1024 mais la colonne VECTOR');

        app(EmbeddingGenerator::class);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidGenerationSettings(): array
    {
        return [
            'fournisseur inconnu' => [['provider' => 'mistral'], 'LLM_PROVIDER=mistral n’est pas un fournisseur connu (valeurs acceptées : ollama, fake).'],
            'fournisseur vide' => [['provider' => null], 'LLM_PROVIDER est vide : choisir le fournisseur (valeurs acceptées : ollama, fake).'],
            'adresse manquante' => [['url' => null], 'LLM_API_URL est vide : indiquer l’adresse du serveur, par exemple http://localhost:11434.'],
            'adresse avec /v1' => [['url' => 'http://localhost:11434/v1'], 'LLM_API_URL doit être l’adresse de base du serveur, sans /v1 ni /api (par exemple http://localhost:11434).'],
            'adresse avec /api' => [['url' => 'http://localhost:11434/api/chat'], 'LLM_API_URL doit être l’adresse de base du serveur, sans /v1 ni /api (par exemple http://localhost:11434).'],
            'adresse sans http' => [['url' => 'localhost:11434'], 'LLM_API_URL doit être une adresse http:// ou https://, par exemple http://localhost:11434.'],
            'modèle manquant' => [['model' => ''], 'LLM_MODEL est vide : indiquer le modèle à utiliser.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('invalidGenerationSettings')]
    public function test_an_invalid_generation_setting_is_refused_with_a_clear_message(array $settings, string $message): void
    {
        $this->useOllamaForGeneration();

        foreach ($settings as $key => $value) {
            Config::set("ai.llm.{$key}", $value);
        }

        $this->expectExceptionObject(new AiConfigurationException($message));

        app(TextGenerator::class);
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function promptsWithoutRoom(): array
    {
        return [
            'réponse aussi longue que le contexte' => [2048, 2048, 2000],
            'réponse trop longue pour la question la plus longue' => [4096, 1500, 2000],
            'question trop longue pour le contexte' => [4096, 300, 10000],
        ];
    }

    #[DataProvider('promptsWithoutRoom')]
    public function test_a_context_too_small_for_the_prompt_is_refused(int $contextTokens, int $maxTokens, int $questionCharacters): void
    {
        $this->useOllamaForGeneration();
        Config::set(['ai.llm.context_tokens' => $contextTokens, 'ai.llm.max_tokens' => $maxTokens, 'ai.questions.max_characters' => $questionCharacters]);

        $this->expectException(AiConfigurationException::class);
        $this->expectExceptionMessage('LLM_CONTEXT_TOKENS');

        app(TextGenerator::class);
    }

    public function test_the_default_context_leaves_room_for_the_longest_question(): void
    {
        $this->useOllamaForGeneration();
        Config::set(['ai.llm.context_tokens' => 4096, 'ai.llm.max_tokens' => 300, 'ai.questions.max_characters' => 2000]);

        $this->assertInstanceOf(TextGenerator::class, app(TextGenerator::class));
    }

    public function test_the_fake_provider_ignores_the_context_size(): void
    {
        Config::set(['ai.llm.provider' => 'fake', 'ai.llm.context_tokens' => 1024, 'ai.llm.max_tokens' => 4096]);

        $this->assertInstanceOf(TextGenerator::class, app(TextGenerator::class));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validKeepAlives(): array
    {
        return [
            'minutes' => ['10m'],
            'heures et minutes' => ['1h30m'],
            'heures décimales' => ['2.5h'],
            'toujours, en secondes' => ['-1'],
            'toujours, en durée' => ['-1s'],
            'décharger aussitôt' => ['0'],
            'secondes' => ['300'],
        ];
    }

    #[DataProvider('validKeepAlives')]
    public function test_a_keep_alive_understood_by_ollama_is_accepted(string $keepAlive): void
    {
        $this->useOllamaForGeneration();
        Config::set('ai.llm.keep_alive', $keepAlive);

        $this->assertInstanceOf(ObservedTextGenerator::class, app(TextGenerator::class));
    }

    public function test_an_invalid_embeddings_keep_alive_names_its_variable_without_its_value(): void
    {
        $this->useOllamaForEmbeddings();
        Config::set('ai.embeddings.keep_alive', 'motdepasse');

        $this->expectExceptionObject(new AiConfigurationException(str_replace('LLM_', 'EMBED_', self::KEEP_ALIVE_MESSAGE)));

        app(EmbeddingGenerator::class);
    }

    public function test_the_fake_provider_ignores_keep_alive(): void
    {
        Config::set('ai.llm.keep_alive', 'abc');

        $this->assertInstanceOf(FakeTextGenerator::class, app(TextGenerator::class));
    }

    public function test_embeddings_without_a_dimension_are_refused(): void
    {
        Config::set('ai.embeddings.dim', null);

        $this->expectExceptionObject(new AiConfigurationException(
            'EMBED_DIM est vide ou invalide : indiquer la taille des vecteurs du modèle d’embeddings, un entier de 1 à 16383 (768 pour nomic-embed-text).',
        ));

        app(EmbeddingGenerator::class);
    }

    public function test_an_unknown_embeddings_provider_names_its_variable(): void
    {
        Config::set('ai.embeddings.provider', 'openai');

        $this->expectExceptionObject(new AiConfigurationException(
            'EMBED_PROVIDER=openai n’est pas un fournisseur connu (valeurs acceptées : ollama, fake).',
        ));

        app(EmbeddingGenerator::class);
    }

    private function useOllamaForEmbeddings(): void
    {
        Config::set('ai.embeddings.provider', 'ollama');
        Config::set('ai.embeddings.url', 'http://localhost:11434');
        Config::set('ai.embeddings.model', 'nomic-embed-text');
    }

    private function useOllamaForGeneration(): void
    {
        Config::set('ai.llm.provider', 'ollama');
        Config::set('ai.llm.url', 'http://localhost:11434');
        Config::set('ai.llm.model', 'llama3.2');
    }
}
