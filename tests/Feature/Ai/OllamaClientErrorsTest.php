<?php

namespace Tests\Feature\Ai;

use App\Ai\Exceptions\AiInvalidResponseException;
use App\Ai\Exceptions\AiNetworkException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Ai\Ollama\OllamaClient;
use App\Enums\AiRetry;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Psr7\Exception\TimeoutException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Fixtures\ChunkedStream;
use Tests\TestCase;

/**
 * Classement des échecs d'Ollama par OllamaClient, seul endroit qui parle HTTP au serveur :
 * une exception par cas (quota, délai, indisponible, réseau, réponse invalide), avec ce
 * qu'elle autorise comme nouvelle tentative. Les nouvelles tentatives elles-mêmes sont
 * testées dans OllamaClientRetryTest.
 */
class OllamaClientErrorsTest extends TestCase
{
    private const string SECRET = 'Contrat confidentiel numéro 4521';

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        Http::preventStrayRequests();
        Config::set('ai.llm.url', 'http://ollama.test:11434');
        Config::set('ai.llm.key', null);
        Config::set('ai.llm.model', 'llama3.2');
        Config::set('ai.llm.connect_timeout', 7);
        Config::set('ai.llm.timeout', 150);
        Config::set('ai.llm.retry.max_attempts', 1);
        Config::set('ai.embeddings.url', 'http://ollama.test:11434');
        Config::set('ai.embeddings.model', 'nomic-embed-text');
        Config::set('ai.embeddings.retry.max_attempts', 1);
        Config::set('ai.circuit.failure_threshold', 100);
    }

    /**
     * @return array<string, array{int, mixed, array<string, string>, class-string<AiProviderException>, AiRetry}>
     */
    public static function httpFailures(): array
    {
        $busy = ['error' => 'server busy, please try again. maximum pending requests exceeded'];

        return [
            '429' => [429, [], [], AiQuotaExceededException::class, AiRetry::Transient],
            '503 serveur occupé' => [503, $busy, [], AiQuotaExceededException::class, AiRetry::Transient],
            '503 modèle en chargement' => [503, ['error' => 'loading model'], [], AiProviderUnavailableException::class, AiRetry::Transient],
            '500' => [500, [], [], AiProviderUnavailableException::class, AiRetry::IdempotentOnly],
            '502' => [502, [], [], AiProviderUnavailableException::class, AiRetry::IdempotentOnly],
            '504' => [504, [], [], AiProviderUnavailableException::class, AiRetry::IdempotentOnly],
            '404 modèle introuvable' => [404, ['error' => 'model "llama9" not found'], [], AiProviderUnavailableException::class, AiRetry::Never],
            '401 accès refusé' => [401, [], [], AiProviderUnavailableException::class, AiRetry::Never],
            '403 accès refusé' => [403, [], [], AiProviderUnavailableException::class, AiRetry::Never],
            '400 demande refusée' => [400, ['error' => 'invalid options'], [], AiProviderUnavailableException::class, AiRetry::Never],
        ];
    }

    /**
     * @param  array<string, string>  $headers
     * @param  class-string<AiProviderException>  $expected
     */
    #[DataProvider('httpFailures')]
    public function test_an_http_failure_is_classified_by_its_status(int $status, mixed $body, array $headers, string $expected, AiRetry $retry): void
    {
        Http::fake(['*' => Http::response($body, $status, $headers)]);

        $exception = $this->catchJson();

        $this->assertInstanceOf($expected, $exception);
        $this->assertSame($retry, $exception->retry);
        $this->assertSame($status, $exception->status);
        $this->assertSame('ollama', $exception->provider);
    }

    /**
     * @param  array<string, string>  $headers
     * @param  class-string<AiProviderException>  $expected
     */
    #[DataProvider('httpFailures')]
    public function test_an_http_failure_of_the_stream_is_classified_the_same_way(int $status, mixed $body, array $headers, string $expected, AiRetry $retry): void
    {
        $stream = new ChunkedStream([(string) json_encode($body)]);
        Http::fake(['*' => Http::response($stream, $status, $headers)]);

        try {
            OllamaClient::fromConfig('llm')->postStream('/api/chat', ['model' => 'llama3.2']);
            $this->fail('Une exception était attendue.');
        } catch (AiProviderException $exception) {
            $this->assertInstanceOf($expected, $exception);
            $this->assertSame($retry, $exception->retry);
            $this->assertTrue($stream->closed);
        }
    }

    public function test_retry_after_is_read_from_the_headers_of_a_429(): void
    {
        Http::fake(['*' => Http::response([], 429, ['Retry-After' => '3'])]);

        $exception = $this->catchJson();

        $this->assertInstanceOf(AiQuotaExceededException::class, $exception);
        $this->assertSame(3, $exception->retryAfterSeconds);
    }

    /**
     * @return array<string, array{ConnectionException, class-string<AiProviderException>, AiRetry}>
     */
    public static function transportFailures(): array
    {
        return [
            'connexion refusée (cURL 7)' => [self::connectionFailure('cURL error 7: Failed to connect to localhost port 11434'), AiProviderUnavailableException::class, AiRetry::Transient],
            'connexion refusée (flux PHP)' => [self::connectionFailure('Connection refused for URI http://localhost:11434/api/chat'), AiProviderUnavailableException::class, AiRetry::Transient],
            'délai de connexion' => [self::connectionFailure('cURL error 28: Connection timed out after 7001 milliseconds', ConnectTimeoutException::class), AiTimeoutException::class, AiRetry::IdempotentOnly],
            'silence trop long' => [self::connectionFailure('cURL error 28: Operation timed out after 150001 milliseconds with 0 bytes received', NetworkTimeoutException::class), AiTimeoutException::class, AiRetry::Never],
            'DNS' => [self::connectionFailure('cURL error 6: Could not resolve host: ollama.invalid'), AiNetworkException::class, AiRetry::IdempotentOnly],
            'SSL' => [self::connectionFailure('cURL error 35: SSL connect error'), AiNetworkException::class, AiRetry::IdempotentOnly],
            'certificat refusé' => [self::connectionFailure('cURL error 60: SSL certificate problem'), AiNetworkException::class, AiRetry::IdempotentOnly],
            'réponse vide' => [self::connectionFailure('cURL error 52: Empty reply from server'), AiNetworkException::class, AiRetry::IdempotentOnly],
            'connexion coupée' => [self::connectionFailure('cURL error 56: Recv failure: Connection reset by peer'), AiNetworkException::class, AiRetry::IdempotentOnly],
            'cURL 28 sans type (connexion)' => [self::connectionFailure('cURL error 28: Connection timed out after 7001 milliseconds'), AiTimeoutException::class, AiRetry::IdempotentOnly],
            'cURL 28 sans type (silence)' => [self::connectionFailure('cURL error 28: Operation timed out after 150001 milliseconds'), AiTimeoutException::class, AiRetry::Never],
            'erreur inconnue' => [new ConnectionException('quelque chose'), AiNetworkException::class, AiRetry::IdempotentOnly],
        ];
    }

    /**
     * @param  class-string<AiProviderException>  $expected
     */
    #[DataProvider('transportFailures')]
    public function test_a_transport_failure_is_classified(ConnectionException $failure, string $expected, AiRetry $retry): void
    {
        Http::fake(fn () => throw $failure);

        $exception = $this->catchJson();

        $this->assertInstanceOf($expected, $exception);
        $this->assertSame($retry, $exception->retry);
        $this->assertSame($failure, $exception->getPrevious());
    }

    public function test_an_unreadable_body_is_an_invalid_response_that_is_never_retried(): void
    {
        Http::fake(['*' => Http::response('<html>Bad gateway</html>', 200)]);

        $exception = $this->catchJson();

        $this->assertInstanceOf(AiInvalidResponseException::class, $exception);
        $this->assertSame(AiRetry::Never, $exception->retry);
    }

    public function test_a_silence_in_the_middle_of_a_stream_is_a_timeout_that_is_never_retried(): void
    {
        $exception = $this->catchStreamLines(['{"n":1}'."\n", new TimeoutException('Stream timed out')]);

        $this->assertInstanceOf(AiTimeoutException::class, $exception);
        $this->assertSame(AiRetry::Never, $exception->retry);
    }

    public function test_a_network_failure_in_the_middle_of_a_stream_is_a_network_error(): void
    {
        $exception = $this->catchStreamLines(['{"n":1}'."\n", new RuntimeException('connection reset')]);

        $this->assertInstanceOf(AiNetworkException::class, $exception);
        $this->assertSame(AiRetry::Never, $exception->retry);
    }

    public function test_a_programming_error_in_a_stream_is_not_disguised_as_a_network_failure(): void
    {
        $stream = new ChunkedStream(['{"n":1}'."\n", new \LogicException('bogue du code')]);
        Http::fake(['*' => Http::response($stream)]);

        $this->expectException(\LogicException::class);

        iterator_to_array(OllamaClient::fromConfig('llm')->postStream('/api/chat', []), false);
    }

    public function test_errors_after_a_successful_retry_still_report_the_calls_made(): void
    {
        Config::set('ai.llm.retry.max_attempts', 3);
        $stream = new ChunkedStream(['{"n":1}'."\n", new RuntimeException('connection reset')]);
        Http::fake(['*' => Http::sequence()->push([], 503)->push($stream)->push([], 503)->push(['error' => 'boom'])]);

        try {
            iterator_to_array(OllamaClient::fromConfig('llm')->postStream('/api/chat', []), false);
            $this->fail('Une exception était attendue.');
        } catch (AiProviderException $exception) {
            $this->assertSame(2, $exception->attempts);
        }

        $exception = $this->catchJson();
        $this->assertSame(2, $exception->attempts);
    }

    public function test_unreadable_json_in_a_stream_is_an_invalid_response(): void
    {
        $exception = $this->catchStreamLines(["pas du json\n"]);

        $this->assertInstanceOf(AiInvalidResponseException::class, $exception);
    }

    public function test_a_stream_that_exceeds_its_total_duration_is_a_timeout(): void
    {
        Config::set('ai.llm.timeout', 1);
        $slow = static function (): string {
            usleep(1_100_000);

            return '{"n":1}'."\n";
        };

        $exception = $this->catchStreamLines([$slow, '{"n":2}'."\n"]);

        $this->assertInstanceOf(AiTimeoutException::class, $exception);
        $this->assertStringContainsString('durée totale', $exception->getMessage());
    }

    public function test_the_error_field_of_the_server_is_kept_for_the_logs_only(): void
    {
        Http::fake(['*' => Http::response(['error' => 'model "llama9" not found'], 404)]);

        $exception = $this->catchJson();

        $this->assertSame('model "llama9" not found', $exception->providerError);
        $this->assertStringNotContainsString('llama9', $exception->getMessage());
    }

    public function test_the_error_field_is_cleaned_and_truncated(): void
    {
        $dirty = "boom\x00\x1b[31m\n".str_repeat('x', 400).' '.self::SECRET;
        Http::fake(['*' => Http::response(['error' => $dirty], 400)]);

        $exception = $this->catchJson();

        $this->assertNotNull($exception->providerError);
        $this->assertLessThanOrEqual(120, mb_strlen($exception->providerError));
        $this->assertSame(0, preg_match('/[\x00-\x1f\x7f]/', $exception->providerError));
        $this->assertStringNotContainsString(self::SECRET, $exception->providerError);
    }

    public function test_the_api_key_is_removed_from_the_error_field(): void
    {
        Config::set('ai.llm.key', 'cle-secrete-123');
        Http::fake(['*' => Http::response(['error' => 'bad token cle-secrete-123'], 401)]);

        $exception = $this->catchJson();

        $this->assertStringNotContainsString('cle-secrete-123', (string) $exception->providerError);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function errorsWithUrlCredentials(): array
    {
        return [
            'utilisateur et mot de passe' => ['Post "http://admin:mot2passe@ollama:11434/api/chat": dial tcp', 'mot2passe'],
            'utilisateur seul' => ['upstream https://jeton-secret@proxy.local/api failed', 'jeton-secret'],
            'schéma en majuscules' => ['HTTP://u:p4ss@h/api refused', 'p4ss'],
            'mot de passe avec une barre oblique' => ['dial http://user:pa/ss@proxy:3128 failed', 'pa/ss'],
            'mot de passe avec un arobase' => ['dial http://user:p@ssw0rd@proxy:3128 failed', 'ssw0rd'],
        ];
    }

    #[DataProvider('errorsWithUrlCredentials')]
    public function test_url_credentials_are_removed_from_the_error_field(string $error, string $secret): void
    {
        Http::fake(['*' => Http::response(['error' => $error], 500)]);

        $exception = $this->catchJson();

        $this->assertNotNull($exception->providerError);
        $this->assertStringNotContainsString($secret, $exception->providerError);
        $this->assertStringContainsString('://', $exception->providerError);
    }

    public function test_url_credentials_are_removed_from_an_error_line_of_the_stream(): void
    {
        $exception = $this->catchStreamLines(['{"error":"proxy http://u:secret9@h/api down"}'."\n"]);

        $this->assertStringNotContainsString('secret9', (string) $exception->providerError);
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function configurationStatuses(): array
    {
        return [
            'modèle introuvable (404)' => [404, true],
            'non authentifié (401)' => [401, true],
            'accès refusé (403)' => [403, true],
            'demande invalide (400)' => [400, false],
            'erreur serveur (500)' => [500, false],
            'quota (429)' => [429, false],
        ];
    }

    #[DataProvider('configurationStatuses')]
    public function test_a_missing_model_or_a_refused_access_is_a_configuration_error(int $status, bool $misconfigured): void
    {
        Http::fake(['*' => Http::response(['error' => 'x'], $status)]);

        $exception = $this->catchJson();

        $this->assertSame($misconfigured, $exception->isMisconfiguration());

        if ($misconfigured) {
            $this->assertSame(AiRetry::Never, $exception->retry);
            $this->assertFalse($exception->isOutage());
        }
    }

    public function test_a_body_that_is_not_json_gives_no_error_text(): void
    {
        Http::fake(['*' => Http::response('<html>'.self::SECRET.'</html>', 502)]);

        $exception = $this->catchJson();

        $this->assertNull($exception->providerError);
    }

    public function test_no_message_quotes_the_prompt_or_the_response_body(): void
    {
        Http::fake(['*' => Http::response(['error' => self::SECRET], 500)]);

        $exception = $this->catchJson();

        $this->assertStringNotContainsString(self::SECRET, $exception->getMessage());
        $this->assertStringNotContainsString(self::SECRET, (string) $exception->getPrevious()?->getMessage());
    }

    /**
     * @param  class-string<ConnectException|NetworkTimeoutException>  $type
     */
    private static function connectionFailure(string $message, string $type = ConnectException::class): ConnectionException
    {
        $previous = new $type($message, new PsrRequest('POST', 'http://ollama.test:11434/api/chat'));

        return new ConnectionException($message, 0, $previous);
    }

    private function catchJson(): AiProviderException
    {
        try {
            OllamaClient::fromConfig('llm')->postJson('/api/chat', ['messages' => [['content' => self::SECRET]]]);
        } catch (AiProviderException $exception) {
            return $exception;
        }

        $this->fail('Une AiProviderException était attendue.');
    }

    /**
     * @param  list<mixed>  $chunks
     */
    private function catchStreamLines(array $chunks): AiProviderException
    {
        $stream = new ChunkedStream($chunks);
        Http::fake(['*' => Http::response($stream)]);

        try {
            iterator_to_array(OllamaClient::fromConfig('llm')->postStream('/api/chat', ['model' => 'llama3.2']), false);
        } catch (AiProviderException $exception) {
            $this->assertTrue($stream->closed);

            return $exception;
        }

        $this->fail('Une AiProviderException était attendue.');
    }
}
