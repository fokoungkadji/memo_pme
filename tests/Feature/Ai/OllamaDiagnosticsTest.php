<?php

namespace Tests\Feature\Ai;

use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Ollama\CircuitState;
use App\Ai\Ollama\OllamaCircuitBreaker;
use App\Ai\Ollama\OllamaClient;
use App\Ai\Ollama\OllamaLoadedModels;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Lectures de diagnostic : GET /api/ps, liste des modèles chargés, état du disjoncteur.
 * Aucune ne doit modifier le disjoncteur ni faire de nouvelle tentative.
 */
class OllamaDiagnosticsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
        Config::set('ai.llm.url', 'http://ollama.test:11434');
        Config::set('ai.llm.model', 'llama3.2');
        Config::set('ai.llm.key', null);
        Config::set('ai.llm.connect_timeout', 5);
        Config::set('ai.llm.timeout', 150);
        Config::set('ai.circuit', ['failure_threshold' => 3, 'open_seconds' => 15]);
    }

    public function test_get_json_reads_the_answer_with_a_get_request(): void
    {
        Http::fake(['ollama.test:11434/api/ps' => Http::response(['models' => []])]);

        $data = OllamaClient::fromConfig('llm')->getJson('/api/ps');

        $this->assertSame(['models' => []], $data);
        Http::assertSent(fn ($request): bool => $request->method() === 'GET' && $request->url() === 'http://ollama.test:11434/api/ps');
    }

    public function test_get_json_tries_once_and_leaves_the_circuit_alone(): void
    {
        Http::fake(['*' => fn () => Http::response('boom', 500)]);

        for ($call = 0; $call < 4; $call++) {
            try {
                OllamaClient::fromConfig('llm')->getJson('/api/ps');
                $this->fail('Une erreur du serveur doit être levée.');
            } catch (AiProviderException) {
                // attendu
            }
        }

        Http::assertSentCount(4);
        $this->assertSame(CircuitState::Closed, OllamaCircuitBreaker::fromConfig('llm')->state());
        $this->assertSame(0, OllamaCircuitBreaker::fromConfig('llm')->failureCount());
    }

    public function test_get_json_is_not_refused_by_an_open_circuit(): void
    {
        Cache::put('ai:circuit:llm:open', true, 15);
        Http::fake(['*' => Http::response(['models' => []])]);

        $this->assertSame(['models' => []], OllamaClient::fromConfig('llm')->getJson('/api/ps'));
    }

    public function test_get_json_turns_a_refused_connection_into_a_provider_error(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to ollama.test'));

        $this->expectException(AiProviderUnavailableException::class);

        OllamaClient::fromConfig('llm')->getJson('/api/ps');
    }

    public function test_get_json_turns_an_error_field_into_a_provider_error(): void
    {
        Http::fake(['*' => Http::response(['error' => 'detail interne'])]);

        $this->expectException(AiProviderException::class);

        OllamaClient::fromConfig('llm')->getJson('/api/ps');
    }

    public function test_a_model_listed_by_ollama_is_loaded(): void
    {
        Http::fake(['*' => Http::response(['models' => [['name' => 'nomic-embed-text:latest'], ['name' => 'llama3.2:latest', 'model' => 'llama3.2:latest']]])]);

        $loaded = new OllamaLoadedModels(OllamaClient::fromConfig('llm'));

        $this->assertTrue($loaded->isLoaded('llama3.2'));
        $this->assertTrue($loaded->isLoaded('llama3.2:latest'));
    }

    public function test_a_model_listed_by_api_tags_is_installed(): void
    {
        Http::fake(['ollama.test:11434/api/tags' => Http::response(['models' => [['name' => 'nomic-embed-text:latest', 'model' => 'nomic-embed-text:latest'], ['name' => 'qwen2.5:1.5b']]])]);

        $models = new OllamaLoadedModels(OllamaClient::fromConfig('llm'));

        $this->assertTrue($models->isInstalled('nomic-embed-text'));
        $this->assertTrue($models->isInstalled('qwen2.5:1.5b'));
        $this->assertFalse($models->isInstalled('llama3.2'));
        $this->assertFalse($models->isInstalled('qwen2.5:7b'));
        Http::assertSent(fn ($request): bool => $request->method() === 'GET' && $request->url() === 'http://ollama.test:11434/api/tags');
    }

    public function test_a_model_that_is_not_listed_is_not_loaded(): void
    {
        Http::fake(['*' => Http::response(['models' => [['name' => 'llama3.2:latest']]])]);

        $loaded = new OllamaLoadedModels(OllamaClient::fromConfig('llm'));

        $this->assertFalse($loaded->isLoaded('qwen2.5:1.5b'));
        $this->assertFalse($loaded->isLoaded('llama3.2:1b'));
    }

    public function test_an_empty_or_odd_answer_means_nothing_is_loaded(): void
    {
        Http::fake(['*' => Http::sequence()->push([])->push(['models' => 'x'])->push(['models' => [null, 'x', ['name' => 12]]])]);

        $loaded = new OllamaLoadedModels(OllamaClient::fromConfig('llm'));

        $this->assertFalse($loaded->isLoaded('llama3.2'));
        $this->assertFalse($loaded->isLoaded('llama3.2'));
        $this->assertFalse($loaded->isLoaded('llama3.2'));
    }

    public function test_the_circuit_state_reads_without_changing_anything(): void
    {
        $circuit = OllamaCircuitBreaker::fromConfig('llm');

        $this->assertSame(CircuitState::Closed, $circuit->state());

        Cache::put('ai:circuit:llm:failures', 2, 120);
        $this->assertSame(CircuitState::Closed, $circuit->state());
        $this->assertSame(2, $circuit->failureCount());

        Cache::put('ai:circuit:llm:failures', 3, 120);
        $this->assertSame(CircuitState::Trial, $circuit->state());
        $this->assertSame(CircuitState::Trial, $circuit->state(), 'Lire l’état ne réserve pas l’appel d’essai.');
        $this->assertFalse(Cache::has('ai:circuit:llm:probe'));

        Cache::put('ai:circuit:llm:open', true, 15);
        $this->assertSame(CircuitState::Open, $circuit->state());
    }

    public function test_each_section_has_its_own_circuit_state(): void
    {
        Cache::put('ai:circuit:llm:open', true, 15);

        $this->assertSame(CircuitState::Open, OllamaCircuitBreaker::fromConfig('llm')->state());
        $this->assertSame(CircuitState::Closed, OllamaCircuitBreaker::fromConfig('embeddings')->state());
    }
}
