<?php

namespace Tests\Feature\Ai;

use App\Ai\AiFailureLogger;
use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\ChatMessage;
use App\Ai\Data\EmbeddingResult;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Ai\Exceptions\AiInvalidResponseException;
use App\Ai\Exceptions\AiNetworkException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\ObservedEmbeddingGenerator;
use App\Ai\ObservedTextGenerator;
use Generator;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\ScriptedTextGenerator;
use Tests\TestCase;

/**
 * Décorateurs communs à tous les fournisseurs : ils journalisent chaque erreur une seule
 * fois (sans prompt ni texte reçu) et, quand un flux s'interrompt après son début, gardent
 * le texte déjà reçu dans l'exception.
 */
class ObservedGeneratorsTest extends TestCase
{
    private const string PROMPT = 'Contrat confidentiel numéro 4521';

    /** @var list<MessageLogged> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged[] = $event;
        });
    }

    public function test_a_stream_interrupted_after_its_start_keeps_the_text_already_received(): void
    {
        $cause = AiNetworkException::dropped('ollama');
        $stream = $this->textGenerator(chunks: ['Le contrat ', 'dure '], failure: $cause)->stream($this->messages());
        $received = [];

        try {
            foreach ($stream as $chunk) {
                $received[] = $chunk->text;
            }
            $this->fail('Une exception était attendue.');
        } catch (AiStreamInterruptedException $exception) {
            $this->assertSame(['Le contrat ', 'dure '], $received);
            $this->assertSame('Le contrat dure ', $exception->partialText);
            $this->assertSame($cause, $exception->cause());
            $this->assertSame('stream_interrupted', $exception->kind());
        }
    }

    public function test_an_error_before_the_first_chunk_is_not_wrapped(): void
    {
        $cause = AiProviderUnavailableException::connectionRefused('ollama');
        $stream = $this->textGenerator(chunks: [], failure: $cause)->stream($this->messages());

        try {
            iterator_to_array($stream, false);
            $this->fail('Une exception était attendue.');
        } catch (AiProviderException $exception) {
            $this->assertSame($cause, $exception);
        }
    }

    public function test_an_error_raised_when_the_stream_is_opened_is_logged_and_rethrown(): void
    {
        $cause = AiProviderUnavailableException::connectionRefused('ollama');
        $generator = new ObservedTextGenerator($this->openingFailure($cause), 'llama3.2', new AiFailureLogger);

        try {
            $generator->stream($this->messages());
            $this->fail('Une exception était attendue.');
        } catch (AiProviderException $exception) {
            $this->assertSame($cause, $exception);
        }

        $this->assertCount(1, $this->errors());
    }

    public function test_a_complete_stream_gives_its_result_and_logs_nothing(): void
    {
        $stream = $this->textGenerator(chunks: ['Oui.'], failure: null)->stream($this->messages());

        $this->assertSame(['Oui.'], array_map(fn (TextChunk $chunk): string => $chunk->text, iterator_to_array($stream, false)));
        $this->assertSame('Oui.', $stream->getReturn()->text);
        $this->assertSame([], $this->logged);
    }

    public function test_stopping_the_reading_closes_the_inner_stream(): void
    {
        $inner = new ScriptedTextGenerator(['a', 'b', 'c']);
        $stream = $this->observe($inner)->stream($this->messages());

        foreach ($stream as $chunk) {
            break;
        }
        unset($stream);

        $this->assertTrue($inner->streamClosed);
    }

    public function test_generate_logs_the_error_once_and_rethrows_it(): void
    {
        $cause = AiQuotaExceededException::busy('ollama', 429);
        $generator = new ObservedTextGenerator($this->generateFailure($cause), 'llama3.2', new AiFailureLogger);

        try {
            $generator->generate($this->messages());
            $this->fail('Une exception était attendue.');
        } catch (AiProviderException $exception) {
            $this->assertSame($cause, $exception);
        }

        $this->assertCount(1, $this->logged);
    }

    public function test_the_log_has_the_useful_context_and_nothing_sensitive(): void
    {
        $cause = AiProviderUnavailableException::serverError('ollama', 500, null, 'model runner crashed');
        $cause->recordAttempts(2);
        $generator = new ObservedTextGenerator($this->generateFailure($cause), 'llama3.2', new AiFailureLogger);

        try {
            $generator->generate($this->messages());
        } catch (AiProviderException) {
        }

        $this->assertCount(1, $this->logged);
        $event = $this->logged[0];
        $this->assertSame('error', $event->level);
        $this->assertSame([
            'provider' => 'ollama',
            'model' => 'llama3.2',
            'operation' => 'chat',
            'error' => 'unavailable',
            'status' => 500,
            'attempts' => 2,
            'phase' => 'before_response',
            'provider_error' => 'model runner crashed',
        ], array_diff_key($event->context, ['duration_ms' => true]));
        $this->assertIsInt($event->context['duration_ms']);
        $this->assertStringNotContainsString(self::PROMPT, $event->message.json_encode($event->context));
    }

    public function test_the_log_of_an_interrupted_stream_gives_the_length_but_not_the_text(): void
    {
        $generator = $this->textGenerator(chunks: ['Texte du document '.self::PROMPT], failure: AiNetworkException::dropped('ollama'));

        try {
            iterator_to_array($generator->stream($this->messages()), false);
        } catch (AiProviderException) {
        }

        $this->assertCount(1, $this->logged);
        $context = $this->logged[0]->context;
        $this->assertSame('stream', $context['operation']);
        $this->assertSame('during_response', $context['phase']);
        $this->assertSame(mb_strlen('Texte du document '.self::PROMPT), $context['partial_characters']);
        $this->assertSame('network', $context['error']);
        $this->assertStringNotContainsString(self::PROMPT, $this->logged[0]->message.json_encode($context, JSON_UNESCAPED_UNICODE));
    }

    public function test_a_quota_error_is_a_warning_and_a_closed_circuit_is_not_logged_again(): void
    {
        foreach ([AiQuotaExceededException::busy('ollama', 429), AiProviderUnavailableException::circuitOpen('ollama')] as $cause) {
            $generator = new ObservedTextGenerator($this->generateFailure($cause), 'llama3.2', new AiFailureLogger);

            try {
                $generator->generate($this->messages());
            } catch (AiProviderException) {
            }
        }

        $this->assertCount(1, $this->logged);
        $this->assertSame('warning', $this->logged[0]->level);
    }

    /**
     * @return array<string, array{AiProviderUnavailableException}>
     */
    public static function configurationErrors(): array
    {
        return [
            'modèle introuvable' => [AiProviderUnavailableException::modelNotFound('ollama', 'model "llama9" not found')],
            'non authentifié' => [AiProviderUnavailableException::rejected('ollama', 401)],
            'accès refusé' => [AiProviderUnavailableException::rejected('ollama', 403)],
        ];
    }

    #[DataProvider('configurationErrors')]
    public function test_a_configuration_error_is_logged_as_such_at_the_error_level(AiProviderUnavailableException $cause): void
    {
        $generator = new ObservedTextGenerator($this->generateFailure($cause), 'llama9', new AiFailureLogger);

        try {
            $generator->generate($this->messages());
        } catch (AiProviderException) {
        }

        $this->assertCount(1, $this->logged);
        $this->assertSame('error', $this->logged[0]->level);
        $this->assertSame('Configuration de l’IA à corriger.', $this->logged[0]->message);
        $this->assertSame('configuration', $this->logged[0]->context['error']);
        $this->assertSame('llama9', $this->logged[0]->context['model']);
        $this->assertSame($cause->status, $this->logged[0]->context['status']);
    }

    public function test_an_outage_keeps_the_usual_log_message(): void
    {
        $generator = new ObservedTextGenerator($this->generateFailure(AiProviderUnavailableException::connectionRefused('ollama')), 'llama3.2', new AiFailureLogger);

        try {
            $generator->generate($this->messages());
        } catch (AiProviderException) {
        }

        $this->assertSame('Appel à l’IA échoué.', $this->logged[0]->message);
        $this->assertSame('unavailable', $this->logged[0]->context['error']);
    }

    public function test_embeddings_errors_are_logged_with_their_own_operation(): void
    {
        $inner = new class implements EmbeddingGenerator
        {
            public function embed(string $text): EmbeddingResult
            {
                return $this->embedMany([$text]);
            }

            public function embedMany(array $texts): EmbeddingResult
            {
                throw AiInvalidResponseException::wrongDimension('ollama', 768, 384);
            }
        };
        $generator = new ObservedEmbeddingGenerator($inner, 'nomic-embed-text', new AiFailureLogger);

        try {
            $generator->embed(self::PROMPT);
            $this->fail('Une exception était attendue.');
        } catch (AiInvalidResponseException) {
            $context = $this->logged[0]->context;
            $this->assertSame('embed', $context['operation']);
            $this->assertSame('nomic-embed-text', $context['model']);
            $this->assertSame('invalid_response', $context['error']);
            $this->assertStringNotContainsString(self::PROMPT, json_encode($context, JSON_UNESCAPED_UNICODE));
        }
    }

    public function test_a_programming_error_is_left_alone(): void
    {
        $generator = new ObservedTextGenerator($this->generateFailure(null), 'llama3.2', new AiFailureLogger);

        $this->expectException(\InvalidArgumentException::class);

        $generator->generate([]);
    }

    /**
     * @return list<MessageLogged>
     */
    private function errors(): array
    {
        return array_values(array_filter($this->logged, fn (MessageLogged $event): bool => $event->level === 'error'));
    }

    /**
     * @return list<ChatMessage>
     */
    private function messages(): array
    {
        return [ChatMessage::user(self::PROMPT)];
    }

    /**
     * @param  list<string>  $chunks
     */
    private function textGenerator(array $chunks, ?AiProviderException $failure): ObservedTextGenerator
    {
        return $this->observe(new ScriptedTextGenerator($chunks, $failure));
    }

    private function observe(TextGenerator $inner): ObservedTextGenerator
    {
        return new ObservedTextGenerator($inner, 'llama3.2', new AiFailureLogger);
    }

    private function generateFailure(?\Throwable $failure): TextGenerator
    {
        return new class($failure) implements TextGenerator
        {
            public function __construct(private ?\Throwable $failure) {}

            public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult
            {
                if ($messages === []) {
                    throw new \InvalidArgumentException('Messages vides.');
                }

                throw $this->failure ?? new \LogicException('Aucune erreur prévue.');
            }

            public function stream(array $messages, ?GenerationOptions $options = null): Generator
            {
                throw new \LogicException('Non utilisé.');
            }
        };
    }

    private function openingFailure(AiProviderException $failure): TextGenerator
    {
        return new class($failure) implements TextGenerator
        {
            public function __construct(private AiProviderException $failure) {}

            public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult
            {
                throw new \LogicException('Non utilisé.');
            }

            public function stream(array $messages, ?GenerationOptions $options = null): Generator
            {
                throw $this->failure;
            }
        };
    }
}
