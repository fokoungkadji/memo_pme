<?php

namespace Tests\Feature\Ai;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\ChatMessage;
use App\Ai\Exceptions\AiConfigurationException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Ai\Testing\FakeTextGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiProviderFactoryTest extends TestCase
{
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

    public function test_ollama_is_accepted_but_its_adapter_comes_with_task_18_3(): void
    {
        $this->useOllamaForGeneration();

        $this->expectExceptionObject(new AiConfigurationException(
            'L’adaptateur « ollama » n’est pas encore disponible (LLM_PROVIDER) : il arrive avec la tâche 18.3.',
        ));

        app(TextGenerator::class);
    }

    public function test_ollama_embeddings_are_accepted_but_their_adapter_comes_with_task_18_3(): void
    {
        Config::set('ai.embeddings.provider', 'ollama');
        Config::set('ai.embeddings.url', 'http://localhost:11434');
        Config::set('ai.embeddings.model', 'nomic-embed-text');

        $this->expectException(AiConfigurationException::class);
        $this->expectExceptionMessage('(EMBED_PROVIDER)');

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

    public function test_an_address_with_a_trailing_slash_is_accepted(): void
    {
        $this->useOllamaForGeneration();
        Config::set('ai.llm.url', 'https://ia.example.com/');

        $this->expectExceptionMessage('tâche 18.3');

        app(TextGenerator::class);
    }

    public function test_embeddings_without_a_dimension_are_refused(): void
    {
        Config::set('ai.embeddings.dim', null);

        $this->expectExceptionObject(new AiConfigurationException(
            'EMBED_DIM est vide : indiquer la taille des vecteurs du modèle d’embeddings (768 pour nomic-embed-text).',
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

    private function useOllamaForGeneration(): void
    {
        Config::set('ai.llm.provider', 'ollama');
        Config::set('ai.llm.url', 'http://localhost:11434');
        Config::set('ai.llm.model', 'llama3.2');
    }
}
