<?php

namespace Tests\Feature\Ai;

use App\Ai\Exceptions\AiProviderException;
use App\Ai\Ollama\OllamaClient;
use App\Ai\Ollama\OllamaEmbeddingGenerator;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Adaptateur Ollama d'embeddings (/api/embed). Aucune requête réelle.
 * Chaque faux vecteur commence par le numéro du texte : on vérifie ainsi l'ordre.
 */
class OllamaEmbeddingGeneratorTest extends TestCase
{
    private const int DIMENSIONS = 4;

    private const string SECRET = 'Contrat confidentiel numéro 4521';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Config::set('ai.embeddings.url', 'http://ollama.test:11434');
        Config::set('ai.embeddings.model', 'nomic-embed-text');
        Config::set('ai.embeddings.key', null);
        Config::set('ai.embeddings.connect_timeout', 5);
        Config::set('ai.embeddings.timeout', 60);
        Config::set('ai.embeddings.keep_alive', null);
    }

    public function test_embed_gives_the_vector_of_one_text(): void
    {
        $this->fakeOllama();

        $result = $this->generator()->embed('texte 0');

        $this->assertSame([0.0, 0.25, 0.5, 0.75], $result->first());
        $this->assertSame('nomic-embed-text', $result->model);
        $this->assertSame(3, $result->inputTokens);
        $this->assertSame(42, $result->durationMs);

        Http::assertSent(function (Request $request): bool {
            $this->assertSame('http://ollama.test:11434/api/embed', $request->url());
            $this->assertSame(['model' => 'nomic-embed-text', 'input' => ['texte 0']], $request->data());

            return true;
        });
    }

    public function test_texts_are_sent_in_batches_and_the_vectors_keep_their_order(): void
    {
        $this->fakeOllama();
        $texts = array_map(fn (int $index): string => "texte {$index}", range(0, 39));

        $result = $this->generator(batchSize: 16)->embedMany($texts);

        $this->assertCount(40, $result->vectors);
        $this->assertSame(range(0, 39), array_map(fn (array $vector): int => (int) $vector[0], $result->vectors));

        $batches = Http::recorded()->map(fn (array $pair): array => $pair[0]['input'])->all();
        $this->assertSame([16, 16, 8], array_map('count', $batches));
        $this->assertSame(array_slice($texts, 0, 16), $batches[0]);
        $this->assertSame(array_slice($texts, 32), $batches[2]);
    }

    public function test_tokens_and_durations_of_all_batches_are_added_up(): void
    {
        $this->fakeOllama();

        $result = $this->generator(batchSize: 2)->embedMany(['texte 0', 'texte 1', 'texte 2']);

        Http::assertSentCount(2);
        $this->assertSame(6, $result->inputTokens);
        $this->assertSame(84, $result->durationMs);
    }

    public function test_an_empty_list_is_refused_without_any_request(): void
    {
        Http::fake();

        try {
            $this->generator()->embedMany([]);
            $this->fail('Une liste vide aurait dû être refusée.');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function blankTexts(): array
    {
        return [
            'texte vide seul' => [['']],
            'espaces et sauts de ligne' => [["  \n\t "]],
            'espace insécable' => [["\u{00A0}"]],
            'texte vide au milieu d’un lot' => [['Premier texte', '', 'Troisième texte']],
        ];
    }

    /**
     * @param  list<string>  $texts
     */
    #[DataProvider('blankTexts')]
    public function test_a_blank_text_is_refused_without_any_request(array $texts): void
    {
        Http::fake();

        try {
            $this->generator()->embedMany($texts);
            $this->fail('Un texte vide aurait dû être refusé.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('vide', $exception->getMessage());
            Http::assertNothingSent();
        }
    }

    public function test_embed_refuses_a_blank_text_too(): void
    {
        Http::fake();

        $this->expectException(InvalidArgumentException::class);

        $this->generator()->embed('   ');
    }

    public function test_keep_alive_and_timeouts_come_from_the_configuration(): void
    {
        Config::set('ai.embeddings.keep_alive', '-1');
        $sentOptions = [];
        Http::fake(function (Request $request, array $options) use (&$sentOptions) {
            $sentOptions = $options;

            return Http::response($this->embedResponse(1));
        });

        $this->generator()->embed('texte 0');

        Http::assertSent(fn (Request $request): bool => $request['keep_alive'] === -1);
        $this->assertSame(5, $sentOptions['connect_timeout']);
        $this->assertSame(60, $sentOptions['timeout']);
    }

    public function test_a_vector_of_the_wrong_dimension_is_refused(): void
    {
        Http::fake(['*' => Http::response(['model' => 'nomic-embed-text', 'embeddings' => [[0.1, 0.2, 0.3]]])]);

        $exception = $this->catchProviderError(fn () => $this->generator()->embed(self::SECRET));

        $this->assertStringContainsString('3 dimensions au lieu de 4', $exception->getMessage());
    }

    public function test_a_wrong_number_of_vectors_is_refused(): void
    {
        Http::fake(['*' => Http::response($this->embedResponse(1))]);

        $exception = $this->catchProviderError(fn () => $this->generator()->embedMany(['texte 0', self::SECRET]));

        $this->assertStringContainsString('1 vecteurs pour 2 textes', $exception->getMessage());
    }

    /**
     * @return array<string, array{string|array<string, mixed>, int, string}>
     */
    public static function unusableResponses(): array
    {
        return [
            'erreur HTTP' => [['error' => 'model not found'], 404, 'introuvable'],
            'pas du JSON' => ['Bad gateway', 200, 'illisible'],
            'vecteurs absents' => [['model' => 'nomic-embed-text'], 200, '« embeddings »'],
            'vecteurs qui ne sont pas une liste' => [['embeddings' => 'abc'], 200, '« embeddings »'],
            'valeur non numérique' => [['embeddings' => [[0.1, 'a', 0.3, 0.4]]], 200, '« embeddings »'],
            'erreur signalée avec un code 200' => [['error' => 'input too long'], 200, 'erreur pendant la réponse'],
        ];
    }

    /**
     * @param  string|array<string, mixed>  $body
     */
    #[DataProvider('unusableResponses')]
    public function test_an_unusable_response_is_a_provider_error(string|array $body, int $status, string $message): void
    {
        Http::fake(['*' => Http::response($body, $status)]);

        $exception = $this->catchProviderError(fn () => $this->generator()->embed(self::SECRET));

        $this->assertStringContainsString($message, $exception->getMessage());
    }

    private function generator(int $batchSize = 16): OllamaEmbeddingGenerator
    {
        return new OllamaEmbeddingGenerator(
            OllamaClient::fromConfig('embeddings'),
            (string) config('ai.embeddings.model'),
            self::DIMENSIONS,
            $batchSize,
            config('ai.embeddings.keep_alive'),
        );
    }

    /**
     * Répond à chaque lot par un vecteur [n, 0.25, 0.5, 0.75] par texte « texte n ».
     */
    private function fakeOllama(): void
    {
        Http::fake(function (Request $request) {
            $indexes = array_map(fn (string $text): int => (int) substr($text, 6), $request['input']);

            return Http::response($this->embedResponse(count($indexes), $indexes));
        });
    }

    /**
     * @param  list<int>|null  $indexes
     * @return array<string, mixed>
     */
    private function embedResponse(int $count, ?array $indexes = null): array
    {
        return [
            'model' => 'nomic-embed-text',
            'embeddings' => array_map(fn (int $index): array => [$index, 0.25, 0.5, 0.75], $indexes ?? range(0, $count - 1)),
            'total_duration' => 42_123_456,
            'load_duration' => 1_234_567,
            'prompt_eval_count' => 3,
        ];
    }

    /**
     * @param  callable(): mixed  $call
     */
    private function catchProviderError(callable $call): AiProviderException
    {
        try {
            $call();
        } catch (AiProviderException $exception) {
            $this->assertStringNotContainsString(self::SECRET, $exception->getMessage());

            return $exception;
        }

        $this->fail('Une AiProviderException était attendue.');
    }
}
