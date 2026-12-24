<?php

namespace Tests\Feature\Ai;

use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Ollama\OllamaClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Disjoncteur d'OllamaClient : quand le serveur est en panne (connexion refusée, erreur 5xx),
 * les appels suivants échouent aussitôt, sans appeler Ollama, pendant quelques secondes.
 */
class OllamaCircuitBreakerTest extends TestCase
{
    private int $calls = 0;

    /** @var callable(): mixed */
    private $responder;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Sleep::fake();
        Http::preventStrayRequests();
        Config::set('ai.circuit', ['failure_threshold' => 3, 'open_seconds' => 15]);
        Http::fake(function () {
            $this->calls++;

            return ($this->responder)();
        });

        foreach (['llm', 'embeddings'] as $section) {
            Config::set("ai.{$section}.url", 'http://ollama.test:11434');
            Config::set("ai.{$section}.model", 'modele-test');
            Config::set("ai.{$section}.retry", ['max_attempts' => 1, 'base_delay_ms' => 500, 'max_delay_ms' => 2000]);
        }
    }

    public function test_the_circuit_opens_after_consecutive_outages_and_stops_calling_ollama(): void
    {
        $this->serverIsDown();

        $this->failCalls(3);
        $this->assertSame(3, $this->calls);

        $exception = $this->callLlm();

        $this->assertSame(3, $this->calls, 'Aucun appel ne doit partir quand le circuit est ouvert.');
        $this->assertInstanceOf(AiProviderUnavailableException::class, $exception);
        $this->assertSame('unavailable', $exception->kind());
    }

    public function test_the_circuit_closes_after_the_open_delay_and_one_failure_reopens_it_at_once(): void
    {
        Carbon::setTestNow('2026-12-24 10:00:00');
        $this->serverIsDown();
        $this->failCalls(3);

        Carbon::setTestNow('2026-12-24 10:00:16');
        $this->callLlm();
        $this->assertSame(4, $this->calls, 'Après le délai, un appel d’essai part.');

        $this->callLlm();
        $this->assertSame(4, $this->calls, 'Un seul échec suffit à rouvrir le circuit.');

        Carbon::setTestNow();
    }

    public function test_a_success_closes_the_circuit_and_resets_the_count(): void
    {
        Carbon::setTestNow('2026-12-24 10:00:00');
        $this->serverIsDown();
        $this->failCalls(3);

        Carbon::setTestNow('2026-12-24 10:00:16');
        $this->serverRespondsWith(['ok' => true]);
        $this->assertSame(['ok' => true], OllamaClient::fromConfig('llm')->postJson('/api/chat', []));

        $this->serverIsDown();
        $this->failCalls(2);
        $before = $this->calls;
        $this->callLlm();

        $this->assertSame($before + 1, $this->calls, 'Deux échecs après un succès ne rouvrent pas le circuit.');

        Carbon::setTestNow();
    }

    public function test_outages_spread_over_more_than_two_minutes_do_not_open_the_circuit(): void
    {
        Carbon::setTestNow('2026-12-24 10:00:00');
        $this->serverIsDown();
        $this->failCalls(2);

        Carbon::setTestNow('2026-12-24 10:02:01');
        $this->failCalls(2);

        $this->callLlm();
        $this->assertSame(5, $this->calls, 'Les deux premières pannes sont sorties de la fenêtre de 120 s : le circuit reste fermé.');

        $this->callLlm();
        $this->assertSame(5, $this->calls, 'Trois pannes dans la fenêtre : le circuit s’ouvre.');

        Carbon::setTestNow();
    }

    public function test_a_success_in_between_resets_the_count(): void
    {
        $this->serverIsDown();
        $this->failCalls(2);
        $this->serverRespondsWith(['ok' => true]);
        OllamaClient::fromConfig('llm')->postJson('/api/chat', []);

        $this->serverIsDown();
        $this->failCalls(2);

        $before = $this->calls;
        $this->callLlm();
        $this->assertSame($before + 1, $this->calls);
    }

    public function test_errors_that_are_not_outages_do_not_open_the_circuit(): void
    {
        foreach ([[404, ['error' => 'not found']], [401, []], [400, []], [429, []], [200, '<html>']] as [$status, $body]) {
            $this->serverRespondsWith($body, $status);

            $this->failCalls(5);
        }

        $before = $this->calls;
        $this->callLlm();

        $this->assertSame($before + 1, $this->calls);
    }

    public function test_the_retries_of_one_call_count_as_a_single_failure(): void
    {
        Config::set('ai.llm.retry.max_attempts', 3);
        $this->serverIsDown();

        $this->callLlm();
        $this->callLlm();
        $callsAfterTwoQuestions = $this->calls;
        $this->callLlm();

        $this->assertSame(6, $callsAfterTwoQuestions);
        $this->assertSame(9, $this->calls, 'Trois questions ont échoué : le circuit s’ouvre seulement à la troisième.');

        $this->callLlm();
        $this->assertSame(9, $this->calls);
    }

    public function test_a_5xx_error_counts_as_an_outage(): void
    {
        $this->serverRespondsWith([], 502);

        $this->failCalls(3);
        $this->callLlm();

        $this->assertSame(3, $this->calls);
    }

    public function test_a_connection_timeout_counts_as_an_outage_but_a_slow_answer_does_not(): void
    {
        $this->responder = fn () => throw new ConnectionException('timeout', 0, new NetworkTimeoutException('Operation timed out', new PsrRequest('POST', 'http://ollama.test')));
        $this->failCalls(5);
        $before = $this->calls;
        $this->callLlm();
        $this->assertSame($before + 1, $this->calls, 'Un silence pendant la génération n’ouvre pas le circuit.');

        $this->responder = fn () => throw new ConnectionException('timeout', 0, new ConnectTimeoutException('Connection timed out', new PsrRequest('POST', 'http://ollama.test')));
        $this->failCalls(3);
        $before = $this->calls;
        $this->callLlm();

        $this->assertSame($before, $this->calls, 'Un serveur qui ne répond pas à la connexion ouvre le circuit.');
    }

    public function test_only_one_trial_call_goes_through_when_the_circuit_half_opens(): void
    {
        Carbon::setTestNow('2026-12-24 10:00:00');
        $this->serverIsDown();
        $this->failCalls(3);

        Carbon::setTestNow('2026-12-24 10:00:16');
        $trial = $this->callLlm();
        $this->assertSame(4, $this->calls);

        $this->responder = function () {
            $this->assertTrue(Cache::has('ai:circuit:llm:probe') === false, 'Le jeton d’essai est rendu après l’échec.');

            return Http::response(['ok' => true]);
        };
        Carbon::setTestNow('2026-12-24 10:00:20');
        $this->assertNotNull($trial);

        Cache::put('ai:circuit:llm:probe', true, 15);
        $this->callLlm();
        $this->assertSame(4, $this->calls, 'Pendant qu’un essai est en cours, les autres appels sont refusés.');

        Carbon::setTestNow();
    }

    public function test_generation_and_embeddings_have_their_own_circuit(): void
    {
        $this->serverIsDown();
        $this->failCalls(3);

        $this->assertSame(3, $this->calls);

        try {
            OllamaClient::fromConfig('embeddings')->postJson('/api/embed', []);
        } catch (AiProviderException) {
        }

        $this->assertSame(4, $this->calls, 'Le circuit des embeddings reste fermé.');
    }

    public function test_a_stream_is_refused_at_once_when_the_circuit_is_open(): void
    {
        $this->serverIsDown();
        $this->failCalls(3);

        $this->expectException(AiProviderUnavailableException::class);

        OllamaClient::fromConfig('llm')->postStream('/api/chat', []);
    }

    public function test_opening_the_circuit_is_logged_once_and_without_sensitive_data(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event;
        });
        $this->serverIsDown();

        $this->failCalls(3);
        $this->callLlm();
        $this->callLlm();

        $opened = array_values(array_filter($logged, fn (MessageLogged $event): bool => $event->level === 'error'));
        $this->assertCount(1, $opened);
        $this->assertSame('ollama', $opened[0]->context['provider']);
        $this->assertSame('llm', $opened[0]->context['section']);
        $this->assertArrayNotHasKey('operation', $opened[0]->context);
        $this->assertSame(15, $opened[0]->context['open_seconds']);
    }

    private function serverIsDown(): void
    {
        $this->responder = function () {
            throw new ConnectionException('Connection refused', 0, new ConnectException('Connection refused', new PsrRequest('POST', 'http://ollama.test:11434/api/chat')));
        };
    }

    private function serverRespondsWith(mixed $body, int $status = 200): void
    {
        $this->responder = fn () => Http::response($body, $status);
    }

    private function failCalls(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->callLlm();
        }
    }

    private function callLlm(): ?AiProviderException
    {
        try {
            OllamaClient::fromConfig('llm')->postJson('/api/chat', []);
        } catch (AiProviderException $exception) {
            return $exception;
        }

        return null;
    }
}
