<?php

namespace Tests\Feature\Ai;

use App\Ai\Data\ChatMessage;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Ai\Exceptions\AiNetworkException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Ollama\OllamaClient;
use App\Ai\Ollama\OllamaTextGenerator;
use Generator;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Fixtures\ChunkedStream;
use Tests\TestCase;

/**
 * Adaptateur Ollama de génération (/api/chat). Aucune requête réelle : toute
 * requête non simulée échoue (preventStrayRequests).
 */
class OllamaTextGeneratorTest extends TestCase
{
    /**
     * Texte confidentiel d'un document : il ne doit jamais apparaître dans un message d'erreur.
     */
    private const string SECRET = 'Contrat confidentiel numéro 4521';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Config::set('ai.llm.url', 'http://ollama.test:11434/');
        Config::set('ai.llm.model', 'llama3.2');
        Config::set('ai.llm.key', null);
        Config::set('ai.llm.temperature', 0.2);
        Config::set('ai.llm.max_tokens', 300);
        Config::set('ai.llm.connect_timeout', 7);
        Config::set('ai.llm.timeout', 150);
        Config::set('ai.llm.keep_alive', null);
    }

    public function test_generate_reads_the_text_the_model_the_tokens_and_the_duration(): void
    {
        Http::fake(['ollama.test:11434/api/chat' => Http::response($this->completeResponse())]);

        $result = $this->generator()->generate($this->messages());

        $this->assertSame('Le contrat dure deux ans.', $result->text);
        $this->assertSame('llama3.2:latest', $result->model);
        $this->assertSame(812, $result->inputTokens);
        $this->assertSame(9, $result->outputTokens);
        $this->assertSame(28_754, $result->durationMs);
    }

    public function test_generate_sends_the_messages_and_the_options_from_the_configuration(): void
    {
        Http::fake(['*' => Http::response($this->completeResponse())]);

        $this->generator()->generate($this->messages());

        Http::assertSent(function (Request $request): bool {
            $this->assertSame('http://ollama.test:11434/api/chat', $request->url());
            $this->assertSame('POST', $request->method());
            $this->assertSame([
                'model' => 'llama3.2',
                'messages' => [
                    ['role' => 'system', 'content' => 'Réponds seulement à partir des extraits.'],
                    ['role' => 'user', 'content' => self::SECRET],
                ],
                'stream' => false,
                'options' => ['temperature' => 0.2, 'num_predict' => 300, 'num_ctx' => 4096],
            ], $request->data());
            $this->assertFalse($request->hasHeader('Authorization'));

            return true;
        });
    }

    public function test_options_given_by_the_caller_replace_the_configuration(): void
    {
        Http::fake(['*' => Http::response($this->completeResponse())]);

        $options = new GenerationOptions(temperature: 0.0, maxTokens: 50, stop: ['Question :', "\n\n"]);
        $this->generator()->generate($this->messages(), $options);

        Http::assertSent(fn (Request $request): bool => $request['options'] === [
            'temperature' => 0.0,
            'num_predict' => 50,
            'num_ctx' => 4096,
            'stop' => ['Question :', "\n\n"],
        ]);
    }

    public function test_the_context_size_comes_from_the_configuration(): void
    {
        config(['ai.llm.context_tokens' => 8192]);
        Http::fake(['*' => Http::response($this->completeResponse())]);

        $this->generator()->generate($this->messages());

        Http::assertSent(fn (Request $request): bool => $request['options']['num_ctx'] === 8192);
    }

    public function test_the_context_size_is_not_sent_when_the_generator_has_none(): void
    {
        Http::fake(['*' => Http::response($this->completeResponse())]);

        (new OllamaTextGenerator(OllamaClient::fromConfig('llm'), 'llama3.2'))->generate($this->messages());

        Http::assertSent(fn (Request $request): bool => ! array_key_exists('num_ctx', $request['options']));
    }

    public function test_keep_alive_is_not_sent_when_it_is_not_set(): void
    {
        Http::fake(['*' => Http::response($this->completeResponse())]);

        $this->generator()->generate($this->messages());

        Http::assertSent(fn (Request $request): bool => ! array_key_exists('keep_alive', $request->data()));
    }

    /**
     * Ollama lit une durée (« 10m ») ou un nombre de secondes (-1 = toujours) ;
     * la chaîne « -1 » sans unité serait refusée.
     *
     * @return array<string, array{string, string|int}>
     */
    public static function keepAliveValues(): array
    {
        return [
            'durée' => ['10m', '10m'],
            'toujours' => ['-1', -1],
            'décharger aussitôt' => ['0', 0],
        ];
    }

    #[DataProvider('keepAliveValues')]
    public function test_keep_alive_is_sent_when_it_is_set(string $configured, string|int $sent): void
    {
        Config::set('ai.llm.keep_alive', $configured);
        Http::fake(['*' => Http::response($this->completeResponse())]);

        $this->generator()->generate($this->messages());

        Http::assertSent(fn (Request $request): bool => $request['keep_alive'] === $sent);
    }

    public function test_the_timeouts_come_from_the_configuration(): void
    {
        $sentOptions = [];
        Http::fake(function (Request $request, array $options) use (&$sentOptions) {
            $sentOptions = $options;

            return Http::response($this->completeResponse());
        });

        $this->generator()->generate($this->messages());

        $this->assertSame(7, $sentOptions['connect_timeout']);
        $this->assertSame(150, $sentOptions['timeout']);
    }

    public function test_the_api_key_is_sent_as_a_bearer_token_when_it_is_set(): void
    {
        Config::set('ai.llm.key', 'cle-secrete');
        Http::fake(['*' => Http::response($this->completeResponse())]);

        $this->generator()->generate($this->messages());

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer cle-secrete'));
    }

    public function test_an_empty_message_list_is_refused_without_any_request(): void
    {
        Http::fake();

        try {
            $this->generator()->generate([]);
            $this->fail('Une liste vide aurait dû être refusée.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public function test_the_stream_gives_each_piece_as_a_text_chunk_then_the_final_result(): void
    {
        $body = new ChunkedStream([
            $this->streamLine('Le contrat')."\n",
            $this->streamLine(' dure')."\n".substr($this->streamLine(' deux'), 0, 20),
            substr($this->streamLine(' deux'), 20)."\n",
            $this->streamLine(' ans.')."\n",
            json_encode($this->finalStreamLine())."\n",
        ]);
        Http::fake(['*' => Http::response($body)]);

        $stream = $this->generator()->stream($this->messages());
        $pieces = array_map(fn (TextChunk $chunk): string => $chunk->text, iterator_to_array($stream, false));
        $result = $stream->getReturn();

        $this->assertSame(['Le contrat', ' dure', ' deux', ' ans.'], $pieces);
        $this->assertInstanceOf(GenerationResult::class, $result);
        $this->assertSame('Le contrat dure deux ans.', $result->text);
        $this->assertSame('llama3.2:latest', $result->model);
        $this->assertSame(812, $result->inputTokens);
        $this->assertSame(9, $result->outputTokens);
        $this->assertSame(28_754, $result->durationMs);
        $this->assertTrue($body->closed);
    }

    public function test_the_first_piece_is_given_before_the_rest_of_the_answer_is_read(): void
    {
        $body = new ChunkedStream([
            $this->streamLine('Le')."\n",
            $this->streamLine(' contrat')."\n",
            json_encode($this->finalStreamLine())."\n",
        ]);
        Http::fake(['*' => Http::response($body)]);

        $stream = $this->generator()->stream($this->messages());

        $this->assertSame('Le', $stream->current()->text);
        $this->assertSame(1, $body->reads);
    }

    public function test_the_stream_is_requested_in_streaming_mode_with_a_read_timeout(): void
    {
        $sentOptions = [];
        Http::fake(function (Request $request, array $options) use (&$sentOptions) {
            $sentOptions = $options;

            return Http::response(new ChunkedStream([json_encode($this->finalStreamLine())."\n"]));
        });

        $stream = $this->generator()->stream($this->messages());
        iterator_to_array($stream, false);

        Http::assertSent(fn (Request $request): bool => $request['stream'] === true);
        $this->assertTrue($sentOptions['stream']);
        $this->assertSame(150, $sentOptions['timeout']);
        $this->assertSame(150, $sentOptions['read_timeout'], 'Sans read_timeout, Guzzle coupe un flux muet après 60 s.');
    }

    public function test_the_request_is_sent_when_stream_is_called_even_before_reading(): void
    {
        Http::fake(['*' => Http::response(new ChunkedStream([json_encode($this->finalStreamLine())."\n"]))]);

        $this->generator()->stream($this->messages());

        Http::assertSentCount(1);
    }

    public function test_stopping_the_stream_closes_the_connection_and_reads_nothing_more(): void
    {
        $body = new ChunkedStream([
            $this->streamLine('Un')."\n",
            $this->streamLine(' deux')."\n",
            $this->streamLine(' trois')."\n",
            $this->streamLine(' quatre')."\n",
            json_encode($this->finalStreamLine())."\n",
        ]);
        Http::fake(['*' => Http::response($body)]);

        $received = [];
        foreach ($this->generator()->stream($this->messages()) as $chunk) {
            $received[] = $chunk->text;

            if (count($received) === 2) {
                break;
            }
        }

        $this->assertSame(['Un', ' deux'], $received);
        $this->assertTrue($body->closed);
        $this->assertSame(2, $body->reads);
    }

    public function test_empty_pieces_are_not_given(): void
    {
        $body = new ChunkedStream([
            $this->streamLine('')."\n",
            $this->streamLine('Oui.')."\n",
            json_encode($this->finalStreamLine())."\n",
        ]);
        Http::fake(['*' => Http::response($body)]);

        $chunks = iterator_to_array($this->generator()->stream($this->messages()), false);

        $this->assertCount(1, $chunks);
    }

    public function test_an_error_line_in_the_middle_of_the_stream_is_raised(): void
    {
        $body = new ChunkedStream([
            $this->streamLine('Le contrat')."\n",
            json_encode(['error' => 'model runner stopped: '.self::SECRET])."\n",
        ]);
        Http::fake(['*' => Http::response($body)]);

        $exception = $this->catchProviderError(fn () => iterator_to_array($this->generator()->stream($this->messages()), false));

        $this->assertStringContainsString('erreur pendant la réponse', $exception->getMessage());
        $this->assertTrue($body->closed);
    }

    public function test_a_stream_that_ends_without_its_final_line_is_refused(): void
    {
        Http::fake(['*' => Http::response(new ChunkedStream([$this->streamLine('Le contrat')."\n"]))]);

        $exception = $this->catchProviderError(fn () => iterator_to_array($this->generator()->stream($this->messages()), false));

        $this->assertStringContainsString('arrêtée avant la fin', $exception->getMessage());
    }

    public function test_a_network_failure_in_the_middle_of_the_stream_is_a_provider_error(): void
    {
        $body = new ChunkedStream([$this->streamLine('Le contrat')."\n", new RuntimeException('timed out')]);
        Http::fake(['*' => Http::response($body)]);

        $exception = $this->catchProviderError(fn () => iterator_to_array($this->generator()->stream($this->messages()), false));

        $this->assertInstanceOf(AiNetworkException::class, $exception);
        $this->assertTrue($body->closed);
    }

    public function test_an_http_error_of_the_stream_is_raised_when_stream_is_called(): void
    {
        $body = new ChunkedStream([(string) json_encode(['error' => 'model "llama9" not found'])]);
        Http::fake(['*' => Http::response($body, 404)]);

        $exception = $this->catchProviderError(fn () => $this->generator()->stream($this->messages()));

        $this->assertStringContainsString('introuvable', $exception->getMessage());
        $this->assertTrue($body->closed);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function httpErrors(): array
    {
        return [
            'modèle introuvable' => [404, 'introuvable'],
            'erreur du serveur' => [500, 'erreur HTTP 500'],
            'surcharge' => [503, 'erreur HTTP 503'],
        ];
    }

    #[DataProvider('httpErrors')]
    public function test_an_http_error_is_a_provider_error_that_does_not_quote_the_response(int $status, string $message): void
    {
        Http::fake(fn () => Http::response(['error' => 'cannot process: '.self::SECRET], $status));

        $exception = $this->catchProviderError(fn () => $this->generator()->generate($this->messages()));

        $this->assertStringContainsString($message, $exception->getMessage());
    }

    public function test_an_unreachable_server_is_a_provider_error(): void
    {
        Http::fake(fn () => throw new ConnectException('Connection refused', new PsrRequest('POST', 'http://ollama.test:11434/api/chat')));

        $exception = $this->catchProviderError(fn () => $this->generator()->generate($this->messages()));

        $this->assertInstanceOf(AiProviderUnavailableException::class, $exception);
    }

    /**
     * @return array<string, array{string|array<string, mixed>, string}>
     */
    public static function unusableResponses(): array
    {
        return [
            'pas du JSON' => ['<html>Bad gateway</html>', 'illisible'],
            'JSON qui n’est pas un objet' => ['[1, 2]', 'illisible'],
            'message absent' => [['model' => 'llama3.2', 'done' => true], '« message.content »'],
            'texte qui n’est pas une chaîne' => [['model' => 'llama3.2', 'message' => ['content' => 42], 'done' => true], '« message.content »'],
            'erreur signalée avec un code 200' => [['error' => 'unexpected EOF'], 'erreur pendant la réponse'],
        ];
    }

    /**
     * @param  string|array<string, mixed>  $body
     */
    #[DataProvider('unusableResponses')]
    public function test_an_unusable_response_is_a_provider_error(string|array $body, string $message): void
    {
        Http::fake(['*' => Http::response($body)]);

        $exception = $this->catchProviderError(fn () => $this->generator()->generate($this->messages()));

        $this->assertStringContainsString($message, $exception->getMessage());
    }

    public function test_missing_counters_give_null_tokens_and_the_measured_duration(): void
    {
        Http::fake(['*' => Http::response(['model' => 'llama3.2', 'message' => ['role' => 'assistant', 'content' => 'Oui.'], 'done' => true])]);

        $result = $this->generator()->generate($this->messages());

        $this->assertNull($result->inputTokens);
        $this->assertNull($result->outputTokens);
        $this->assertGreaterThanOrEqual(0, $result->durationMs);
        $this->assertSame('Oui.', $result->text);
    }

    private function generator(): OllamaTextGenerator
    {
        return new OllamaTextGenerator(
            OllamaClient::fromConfig('llm'),
            (string) config('ai.llm.model'),
            config('ai.llm.keep_alive'),
            (int) config('ai.llm.context_tokens'),
        );
    }

    /**
     * @return list<ChatMessage>
     */
    private function messages(): array
    {
        return [ChatMessage::system('Réponds seulement à partir des extraits.'), ChatMessage::user(self::SECRET)];
    }

    /**
     * @return array<string, mixed>
     */
    private function completeResponse(): array
    {
        return [
            'model' => 'llama3.2:latest',
            'created_at' => '2026-12-24T10:00:00Z',
            'message' => ['role' => 'assistant', 'content' => 'Le contrat dure deux ans.'],
            'done' => true,
            'done_reason' => 'stop',
            'total_duration' => 28_754_123_456,
            'load_duration' => 12_345_678,
            'prompt_eval_count' => 812,
            'prompt_eval_duration' => 17_900_000_000,
            'eval_count' => 9,
            'eval_duration' => 1_300_000_000,
        ];
    }

    private function streamLine(string $content): string
    {
        return (string) json_encode([
            'model' => 'llama3.2:latest',
            'created_at' => '2026-12-24T10:00:00Z',
            'message' => ['role' => 'assistant', 'content' => $content],
            'done' => false,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function finalStreamLine(): array
    {
        return ['message' => ['role' => 'assistant', 'content' => '']] + $this->completeResponse();
    }

    /**
     * Lance l'appel, vérifie qu'il échoue par une AiProviderException qui ne cite
     * pas le texte du document, et rend l'exception.
     *
     * @param  callable(): mixed  $call
     */
    private function catchProviderError(callable $call): AiProviderException
    {
        try {
            $result = $call();

            if ($result instanceof Generator) {
                iterator_to_array($result, false);
            }
        } catch (AiProviderException $exception) {
            $this->assertStringNotContainsString(self::SECRET, $exception->getMessage());
            $this->assertStringNotContainsString('Contrat confidentiel', (string) $exception->getPrevious()?->getMessage());

            return $exception;
        }

        $this->fail('Une AiProviderException était attendue.');
    }
}
