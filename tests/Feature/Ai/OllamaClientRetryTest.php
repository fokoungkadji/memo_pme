<?php

namespace Tests\Feature\Ai;

use App\Ai\Data\ChatMessage;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Ai\Ollama\OllamaClient;
use App\Ai\Ollama\OllamaEmbeddingGenerator;
use App\Ai\Ollama\OllamaTextGenerator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ChunkedStream;
use Tests\TestCase;

/**
 * Nouvelles tentatives d'OllamaClient : seulement pour une erreur passagère arrivée avant
 * le premier octet de la réponse, avec une attente qui double. Les embeddings (courts, sans
 * effet de bord) sont retentés plus librement que la génération.
 */
class OllamaClientRetryTest extends TestCase
{
    private const string SECRET = 'Contrat confidentiel numéro 4521';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Http::preventStrayRequests();

        foreach (['llm' => 3, 'embeddings' => 4] as $section => $attempts) {
            Config::set("ai.{$section}.url", 'http://ollama.test:11434');
            Config::set("ai.{$section}.key", 'cle-secrete-123');
            Config::set("ai.{$section}.model", 'modele-test');
            Config::set("ai.{$section}.retry", ['max_attempts' => $attempts, 'base_delay_ms' => 500, 'max_delay_ms' => 2000]);
        }

        Config::set('ai.circuit.failure_threshold', 100);
    }

    public function test_a_transient_error_is_retried_with_a_doubling_delay_until_it_works(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 503)->push([], 429)->push(['ok' => true])]);

        $data = $this->llm()->postJson('/api/chat', ['messages' => [self::SECRET]]);

        $this->assertSame(['ok' => true], $data);
        Http::assertSentCount(3);
        Sleep::assertSequence([Sleep::usleep(500_000), Sleep::usleep(1_000_000)]);
    }

    public function test_the_delay_never_exceeds_the_maximum(): void
    {
        Config::set('ai.embeddings.retry', ['max_attempts' => 6, 'base_delay_ms' => 500, 'max_delay_ms' => 2000]);
        Http::fake(fn () => Http::response([], 503));

        $this->catchEmbedding();

        Sleep::assertSequence([
            Sleep::usleep(500_000), Sleep::usleep(1_000_000), Sleep::usleep(2_000_000), Sleep::usleep(2_000_000), Sleep::usleep(2_000_000),
        ]);
    }

    public function test_the_error_reports_how_many_calls_were_made_when_the_retries_run_out(): void
    {
        Http::fake(fn () => Http::response([], 429));

        $exception = $this->catchLlm();

        $this->assertInstanceOf(AiQuotaExceededException::class, $exception);
        $this->assertSame(3, $exception->attempts);
        Http::assertSentCount(3);
    }

    public function test_retry_after_lengthens_the_delay_but_stays_capped(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 429, ['Retry-After' => '1'])->push([], 429, ['Retry-After' => '60'])->push(['ok' => true])]);

        $this->llm()->postJson('/api/chat', []);

        Sleep::assertSequence([Sleep::usleep(1_000_000), Sleep::usleep(2_000_000)]);
    }

    public function test_a_connection_refused_is_retried(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            if (++$calls < 3) {
                throw $this->connectionFailure('Connection refused', ConnectException::class);
            }

            return Http::response(['ok' => true]);
        });

        $this->assertSame(['ok' => true], $this->llm()->postJson('/api/chat', []));
        $this->assertSame(3, $calls);
    }

    /**
     * Erreurs que la génération ne retente jamais ; le booléen dit si les embeddings,
     * eux, les retentent.
     *
     * @return array<string, array{callable(self): mixed, bool}>
     */
    public static function failures(): array
    {
        return [
            '500' => [fn () => Http::response([], 500), true],
            '502' => [fn () => Http::response([], 502), true],
            'délai de connexion' => [fn (self $test) => throw $test->connectionFailure('cURL error 28: Connection timed out', ConnectTimeoutException::class), true],
            'DNS' => [fn (self $test) => throw $test->connectionFailure('cURL error 6: Could not resolve host', ConnectException::class), true],
            'silence trop long' => [fn (self $test) => throw $test->connectionFailure('cURL error 28: Operation timed out', NetworkTimeoutException::class), false],
            'réponse illisible' => [fn () => Http::response('<html>', 200), false],
            'modèle introuvable' => [fn () => Http::response(['error' => 'not found'], 404), false],
            'accès refusé' => [fn () => Http::response([], 401), false],
            'erreur signalée avec un code 200' => [fn () => Http::response(['error' => 'boom'], 200), false],
        ];
    }

    /**
     * @param  callable(self): mixed  $failure
     */
    #[DataProvider('failures')]
    public function test_generation_is_never_retried_for_these_errors(callable $failure, bool $embeddingsRetry): void
    {
        $calls = 0;
        Http::fake(function () use ($failure, &$calls) {
            $calls++;

            return $failure($this);
        });

        $exception = $this->catchLlm();

        $this->assertSame(1, $calls);
        $this->assertSame(1, $exception->attempts);
        Sleep::assertNeverSlept();
        $this->assertIsBool($embeddingsRetry);
    }

    /**
     * @param  callable(self): mixed  $failure
     */
    #[DataProvider('failures')]
    public function test_embeddings_are_retried_more_freely(callable $failure, bool $embeddingsRetry): void
    {
        $calls = 0;
        Http::fake(function () use ($failure, &$calls) {
            $calls++;

            return $failure($this);
        });

        $exception = $this->catchEmbedding();

        $this->assertSame($embeddingsRetry ? 4 : 1, $calls);
        $this->assertSame($embeddingsRetry ? 4 : 1, $exception->attempts);
    }

    public function test_a_stream_that_has_not_started_is_retried(): void
    {
        $lines = new ChunkedStream(['{"n":1}'."\n", '{"n":2}'."\n"]);
        Http::fake(['*' => Http::sequence()->push([], 503)->push($lines)]);

        $received = iterator_to_array($this->llm()->postStream('/api/chat', []), false);

        $this->assertSame([['n' => 1], ['n' => 2]], $received);
        Http::assertSentCount(2);
    }

    public function test_a_stream_that_has_started_is_never_retried(): void
    {
        $lines = new ChunkedStream(['{"n":1}'."\n", new NetworkTimeoutException('coupé', new PsrRequest('POST', 'http://ollama.test'))]);
        Http::fake(['*' => Http::sequence()->push($lines)->push(['ok' => true])]);

        try {
            iterator_to_array($this->llm()->postStream('/api/chat', []), false);
            $this->fail('Une exception était attendue.');
        } catch (AiProviderException) {
            Http::assertSentCount(1);
            Sleep::assertNeverSlept();
        }
    }

    public function test_a_single_attempt_setting_disables_retries(): void
    {
        Config::set('ai.llm.retry.max_attempts', 1);
        Http::fake(fn () => Http::response([], 503));

        $this->catchLlm();

        Http::assertSentCount(1);
    }

    public function test_each_retry_is_logged_without_the_prompt_or_the_key(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event;
        });
        Http::fake(fn () => Http::response(['error' => 'server busy, please try again'], 503));

        $this->catchLlm();

        $retries = array_values(array_filter($logged, fn (MessageLogged $event): bool => $event->level === 'warning'));
        $this->assertCount(2, $retries);
        $this->assertSame(
            ['provider' => 'ollama', 'model' => 'modele-test', 'operation' => 'chat', 'section' => 'llm', 'error' => 'quota_exceeded', 'status' => 503, 'attempt' => 1, 'max_attempts' => 3, 'delay_ms' => 500],
            array_intersect_key($retries[0]->context, array_flip(['provider', 'model', 'operation', 'section', 'error', 'status', 'attempt', 'max_attempts', 'delay_ms'])),
        );

        foreach ($logged as $event) {
            $this->assertStringNotContainsString(self::SECRET, $event->message.json_encode($event->context));
            $this->assertStringNotContainsString('cle-secrete-123', $event->message.json_encode($event->context));
        }
    }

    /**
     * Le journal des nouvelles tentatives nomme l'opération comme celui des échecs
     * (AiFailureLogger) : « chat », « stream » ou « embed ».
     *
     * @return array<string, array{\Closure(): mixed, string, string}>
     */
    public static function operations(): array
    {
        return [
            'génération complète' => [fn (): mixed => new OllamaTextGenerator(OllamaClient::fromConfig('llm'), 'modele-test')->generate([ChatMessage::user('Bonjour')]), 'chat', 'llm'],
            'génération en flux' => [fn (): mixed => new OllamaTextGenerator(OllamaClient::fromConfig('llm'), 'modele-test')->stream([ChatMessage::user('Bonjour')])->current(), 'stream', 'llm'],
            'embeddings' => [fn (): mixed => new OllamaEmbeddingGenerator(OllamaClient::fromConfig('embeddings'), 'modele-test', 4, 16)->embed('Bonjour'), 'embed', 'embeddings'],
        ];
    }

    /**
     * @param  \Closure(): mixed  $call
     */
    #[DataProvider('operations')]
    public function test_the_retry_log_names_the_same_operation_as_the_failure_log(\Closure $call, string $operation, string $section): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event;
        });
        Http::fake(fn () => Http::response([], 503));

        try {
            $call();
            $this->fail('Une AiProviderException était attendue.');
        } catch (AiProviderException) {
        }

        $retries = array_values(array_filter($logged, fn (MessageLogged $event): bool => $event->level === 'warning'));
        $this->assertNotEmpty($retries);

        foreach ($retries as $retry) {
            $this->assertSame($operation, $retry->context['operation']);
            $this->assertSame($section, $retry->context['section']);
        }
    }

    public function test_a_retry_resends_the_same_request_with_the_key(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 503)->push(['ok' => true])]);

        $this->llm()->postJson('/api/chat', ['messages' => [self::SECRET]]);

        $bodies = Http::recorded()->map(fn (array $pair): string => $pair[0]->body())->values();
        $this->assertCount(2, $bodies);
        $this->assertSame($bodies[0], $bodies[1]);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer cle-secrete-123'));
    }

    public function connectionFailure(string $message, string $type): ConnectionException
    {
        return new ConnectionException($message, 0, new $type($message, new PsrRequest('POST', 'http://ollama.test:11434/api/chat')));
    }

    private function llm(): OllamaClient
    {
        return OllamaClient::fromConfig('llm');
    }

    private function catchLlm(): AiProviderException
    {
        try {
            $this->llm()->postJson('/api/chat', ['messages' => [self::SECRET]]);
        } catch (AiProviderException $exception) {
            return $exception;
        }

        $this->fail('Une AiProviderException était attendue.');
    }

    private function catchEmbedding(): AiProviderException
    {
        try {
            OllamaClient::fromConfig('embeddings')->postJson('/api/embed', ['input' => [self::SECRET]]);
        } catch (AiProviderException $exception) {
            return $exception;
        }

        $this->fail('Une AiProviderException était attendue.');
    }
}
