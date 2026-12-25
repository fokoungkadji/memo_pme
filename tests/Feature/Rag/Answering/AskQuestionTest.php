<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Enums\AnswerOutcome;
use App\Enums\AnswerStage;
use App\Enums\MessageRole;
use App\Enums\ReservationPhase;
use App\Enums\ReservationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Exceptions\TooManyQuestionsException;
use App\Models\Conversation;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\User;
use App\Services\CreditReservations;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\Events\QuestionSaved;
use App\Services\Rag\Answering\Events\SourcesCited;
use App\Services\Rag\Answering\Events\SourcesFound;
use App\Services\Rag\Answering\Events\StageReached;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\Answering\HybridChunkRetriever;
use App\Services\Rag\Answering\RagPromptBuilder;
use App\Services\Rag\Answering\StreamingAnswerGenerator;
use App\Services\Rag\ChunkMatch;
use Closure;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Rag\Answering\Fakes\LoggingEmbeddings;
use Tests\Feature\Rag\Answering\Fakes\LoggingPromptBuilder;
use Tests\Feature\Rag\Answering\Fakes\LoggingRetriever;
use Tests\Feature\Rag\Answering\Fakes\RecordingReservations;
use Tests\Feature\Rag\Answering\Fakes\ScriptedAnswerGenerator;
use Tests\Feature\Rag\Answering\Fakes\ShutdownCapturingAskQuestion;
use Tests\Feature\Rag\Answering\Fakes\StepLog;
use Tests\TestCase;
use Throwable;

class AskQuestionTest extends TestCase
{
    use RefreshDatabase;

    private StepLog $log;

    private FakeEmbeddingGenerator $embeddings;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.embeddings.query_prefix' => 'search_query:', 'ai.questions.per_minute' => 60]);
        $this->log = new StepLog;
        $this->embeddings = new FakeEmbeddingGenerator((int) config('ai.embeddings.dim'));
        $this->user = $this->userWith(free: 1);
        $this->useSteps();
    }

    public function test_the_steps_run_in_order_and_the_request_is_reserved_before_any_ai_call(): void
    {
        $context = app(AskQuestion::class)->ask($this->user, 'Quel est le plafond ?');

        $this->assertSame(['embed', 'retrieve', 'prompt', 'generate'], $this->log->steps);
        $this->assertSame(['embed' => true, 'retrieve' => true, 'prompt' => true, 'generate' => true], $this->log->reservedAt);
        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
    }

    public function test_the_context_carries_what_each_step_computed(): void
    {
        $match = $this->match();
        $retriever = new LoggingRetriever($this->log, [$match]);
        $prompt = new LoggingPromptBuilder($this->log);
        $generator = new ScriptedAnswerGenerator($this->log);
        $this->useSteps(retriever: $retriever, prompt: $prompt, generator: $generator);

        $context = app(AskQuestion::class)->ask($this->user, '  Quel   est le plafond ?  ');

        $this->assertSame('Quel est le plafond ?', $context->question);
        $this->assertSame($this->user->id, $context->user->id);
        $this->assertSame($this->embeddings->embed('search_query: Quel est le plafond ?')->first(), $retriever->received?->queryVector);
        $this->assertSame([$match], $prompt->received?->matches);
        $this->assertSame($context->prompt, $generator->received?->prompt);
        $this->assertNotSame([], $context->prompt);
        $this->assertSame('Réponse utile.', $context->answerText);
        $this->assertSame('scripted', $context->generation?->model);
    }

    public function test_the_question_is_embedded_with_the_search_query_prefix(): void
    {
        app(AskQuestion::class)->ask($this->user, 'Quel est le plafond des repas ?');

        $this->embeddings->assertEmbedded('search_query: Quel est le plafond des repas ?');
    }

    public function test_an_answer_confirms_the_reserved_request(): void
    {
        $context = app(AskQuestion::class)->ask($this->user, 'Question');

        $this->assertSame(ReservationStatus::Confirmed, $context->reservation->fresh()?->status);
        $this->assertSame(0, $this->user->fresh()?->free_requests_left);
    }

    public function test_the_stream_reports_the_stages_the_sources_and_the_text(): void
    {
        $match = $this->match();
        $this->useSteps(retriever: new LoggingRetriever($this->log, [$match]));

        $events = iterator_to_array(app(AskQuestion::class)->stream($this->user, 'Question'), false);

        $conversation = Conversation::query()->sole();
        $this->assertEquals([
            new QuestionSaved($conversation->id, $conversation->messages()->where('role', MessageRole::User)->sole()->id),
            new StageReached(AnswerStage::Searching),
            new SourcesFound([$match]),
            new StageReached(AnswerStage::Generating),
            new TextDelta('Réponse'),
            new TextDelta(' utile.'),
            new SourcesCited([]),
        ], $events);
    }

    public function test_only_the_chunks_sent_to_the_model_are_announced_as_sources(): void
    {
        $first = $this->match();
        $second = new ChunkMatch(2, 2, 'Autre note', 0, 'Texte moins utile.', 0, 18, null, 0.4);
        $this->useSteps(retriever: new LoggingRetriever($this->log, [$first, $second]), prompt: new LoggingPromptBuilder($this->log, keep: 1));

        $stream = app(AskQuestion::class)->stream($this->user, 'Question');
        $sources = array_values(array_filter(iterator_to_array($stream, false), fn ($event): bool => $event instanceof SourcesFound));

        $this->assertEquals([new SourcesFound([$first])], $sources);
        $this->assertSame([$first], $stream->getReturn()->sources);
        $this->assertSame([$first, $second], $stream->getReturn()->matches);
    }

    public function test_the_context_carries_the_estimated_size_of_the_prompt(): void
    {
        $context = app(AskQuestion::class)->ask($this->user, 'Question');

        $this->assertGreaterThan(0, $context->estimatedPromptTokens);
        $this->assertStringStartsWith(RagPromptBuilder::INSTRUCTIONS, $context->prompt[0]->content);
    }

    public function test_the_queue_position_is_passed_to_the_caller(): void
    {
        $positions = [];

        app(AskQuestion::class)->ask($this->user, 'Question', function (int $position) use (&$positions): void {
            $positions[] = $position;
        });

        $this->assertSame([1], $positions);
    }

    public function test_each_step_gives_a_sign_of_life_for_its_phase(): void
    {
        $this->freezeSecond();
        $reservations = $this->recordingReservations();

        app(AskQuestion::class)->ask($this->user, 'Question');

        $this->assertSame(
            [ReservationPhase::Queued, ReservationPhase::FirstWords, ReservationPhase::Streaming],
            $reservations->phases,
        );
    }

    public function test_waiting_in_the_queue_gives_a_sign_of_life_at_most_every_few_seconds(): void
    {
        $this->freezeSecond();
        $reservations = $this->recordingReservations();
        $this->app->instance(AnswerGenerator::class, new class($this) implements AnswerGenerator
        {
            public function __construct(private readonly AskQuestionTest $test) {}

            public function generate(AnswerContext $context, ?Closure $onWaiting = null): Generator
            {
                $onWaiting?->__invoke(3);
                $this->test->travel(2)->seconds();
                $onWaiting?->__invoke(2);
                $this->test->travel(AskQuestion::SIGN_OF_LIFE_INTERVAL_SECONDS)->seconds();
                $onWaiting?->__invoke(2);
                $onWaiting?->__invoke(1);

                return (function (): Generator {
                    yield new TextChunk('Réponse');

                    return new GenerationResult('Réponse', 'scripted', 1, 1, 0);
                })();
            }
        });
        $positions = [];

        app(AskQuestion::class)->ask($this->user, 'Question', function (int $position) use (&$positions): void {
            $positions[] = $position;
        });

        $this->assertSame([3, 2, 2, 1], $positions);
        $this->assertSame(
            [ReservationPhase::Queued, ReservationPhase::Queued, ReservationPhase::FirstWords, ReservationPhase::Streaming],
            $reservations->phases,
        );
    }

    public function test_the_text_gives_a_sign_of_life_at_most_every_few_seconds(): void
    {
        $this->freezeSecond();
        $reservations = $this->recordingReservations();
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['a', 'b', 'c']));

        foreach (app(AskQuestion::class)->stream($this->user, 'Question') as $event) {
            if ($event instanceof TextDelta && $event->text === 'b') {
                $this->travel(AskQuestion::SIGN_OF_LIFE_INTERVAL_SECONDS)->seconds();
            }
        }

        $this->assertSame(
            [ReservationPhase::Queued, ReservationPhase::FirstWords, ReservationPhase::Streaming, ReservationPhase::Streaming],
            $reservations->phases,
        );
    }

    public function test_a_failing_sign_of_life_never_breaks_the_answer(): void
    {
        Exceptions::fake();
        $reservations = $this->recordingReservations();
        $reservations->failKeepAlive = true;

        $answer = app(AskQuestion::class)->ask($this->user, 'Question');

        $this->assertSame('Réponse utile.', $answer->answerText);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_no_ai_call_is_made_when_nothing_is_left(): void
    {
        $user = $this->userWith(free: 0);

        try {
            app(AskQuestion::class)->ask($user, 'Question');
            $this->fail('La question aurait dû être refusée.');
        } catch (InsufficientCreditsException $exception) {
            $this->assertSame(__('credits.insufficient'), $exception->getMessage());
        }

        $this->assertSame([], $this->log->steps);
        $this->embeddings->assertNothingEmbedded();
        $this->assertDatabaseCount('credit_reservations', 0);
    }

    public function test_an_invalid_question_consumes_nothing_and_calls_nothing(): void
    {
        $this->expectException(ValidationException::class);

        try {
            app(AskQuestion::class)->ask($this->user, "  \u{200B} ");
        } finally {
            $this->assertSame([], $this->log->steps);
            $this->assertSame(1, $this->user->fresh()?->free_requests_left);
            $this->assertDatabaseCount('credit_reservations', 0);
        }
    }

    public function test_questions_beyond_the_rate_limit_consume_nothing(): void
    {
        config(['ai.questions.per_minute' => 2]);
        $user = $this->userWith(free: 5);
        app(AskQuestion::class)->ask($user, 'Première');
        app(AskQuestion::class)->ask($user, 'Deuxième');
        $this->log->steps = [];

        try {
            app(AskQuestion::class)->ask($user, 'Troisième');
            $this->fail('La troisième question aurait dû être refusée.');
        } catch (TooManyQuestionsException) {
            // attendu
        }

        $this->assertSame([], $this->log->steps);
        $this->assertSame(3, $user->fresh()?->free_requests_left);
        $this->assertDatabaseCount('credit_reservations', 2);
    }

    public function test_a_double_submission_consumes_a_single_request(): void
    {
        $user = $this->userWith(free: 5);
        $first = app(AskQuestion::class)->stream($user, 'Question');
        $first->current();

        try {
            app(AskQuestion::class)->ask($user, 'Question');
            $this->fail('La seconde soumission aurait dû être refusée.');
        } catch (QuestionAlreadyInProgressException $exception) {
            $this->assertSame(__('assistant.errors.in_progress'), $exception->getMessage());
        }

        foreach ($first as $event) {
            // lecture jusqu'au bout
        }

        $this->assertSame(4, $user->fresh()?->free_requests_left);
        $this->assertSame(1, CreditReservation::query()->where('user_id', $user->id)->count());
    }

    /**
     * @return array<string, array{string, Throwable}>
     */
    public static function failures(): array
    {
        return [
            'embedding en échec' => ['embed', AiTimeoutException::waitingForResponse('ollama')],
            'serveur d’embeddings indisponible' => ['embed', AiProviderUnavailableException::connectionRefused('ollama')],
            'recherche en échec' => ['retrieve', new RuntimeException('Base indisponible.')],
            'file pleine' => ['generate', AiQueueTimeoutException::full(2)],
            'attente trop longue dans la file' => ['generate', AiQueueTimeoutException::waitedTooLong(90)],
            'délai de génération dépassé avant le premier morceau' => ['generate', AiTimeoutException::totalDurationExceeded('ollama')],
            'modèle indisponible' => ['generate', AiProviderUnavailableException::circuitOpen('ollama')],
        ];
    }

    #[DataProvider('failures')]
    public function test_the_request_is_refunded_when_a_step_fails(string $step, Throwable $failure): void
    {
        match ($step) {
            'embed' => $this->useSteps(embeddings: new LoggingEmbeddings($this->log, $this->embeddings, $failure)),
            'retrieve' => $this->useSteps(retriever: new LoggingRetriever($this->log, [], $failure)),
            default => $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, failBefore: $failure)),
        };

        $this->assertRefundedAfter($failure, fn () => app(AskQuestion::class)->ask($this->user, 'Question'));
    }

    public function test_an_answer_interrupted_after_its_first_words_is_refunded(): void
    {
        $failure = AiStreamInterruptedException::after('Réponse', AiTimeoutException::waitingForResponse('ollama'));
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Réponse', ' coupée'], failAfterChunk: 1, failure: $failure));

        $this->assertRefundedAfter($failure, fn () => app(AskQuestion::class)->ask($this->user, 'Question'));
    }

    public function test_any_error_after_the_first_words_is_refunded_too(): void
    {
        $failure = new RuntimeException('Erreur inattendue.');
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Réponse', ' coupée'], failAfterChunk: 1, failure: $failure));

        $this->assertRefundedAfter($failure, fn () => app(AskQuestion::class)->ask($this->user, 'Question'));
    }

    public function test_an_empty_answer_is_refunded(): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, [' ', "\n"]));

        $context = app(AskQuestion::class)->ask($this->user, 'Question');

        $this->assertSame(AnswerOutcome::EmptyAnswer, $context->outcome);
        $this->assertSame(ReservationStatus::Refunded, $context->reservation->fresh()?->status);
        $this->assertSame(1, $this->user->fresh()?->free_requests_left);
    }

    public function test_stopping_before_the_first_words_refunds_the_request(): void
    {
        foreach (app(AskQuestion::class)->stream($this->user, 'Question') as $event) {
            if ($event == new StageReached(AnswerStage::Generating)) {
                break;
            }
        }

        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame(1, $this->user->fresh()?->free_requests_left);
    }

    public function test_stopping_after_the_first_words_keeps_the_request(): void
    {
        $generator = new ScriptedAnswerGenerator($this->log, ['Réponse', ' longue', ' encore']);
        $this->useSteps(generator: $generator);

        foreach (app(AskQuestion::class)->stream($this->user, 'Question') as $event) {
            if ($event instanceof TextDelta) {
                break;
            }
        }

        $this->assertFalse($generator->finished);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
        $this->assertSame(0, $this->user->fresh()?->free_requests_left);
    }

    public function test_php_stopping_before_the_first_words_refunds_the_request_at_shutdown(): void
    {
        $ask = app(ShutdownCapturingAskQuestion::class);
        $stream = $ask->stream($this->user, 'Question');
        $stream->current();

        $this->assertCount(1, $ask->shutdownCallbacks);
        ($ask->shutdownCallbacks[0])();

        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame(1, $this->user->fresh()?->free_requests_left);
    }

    public function test_php_stopping_after_the_first_words_keeps_the_request_at_shutdown(): void
    {
        $ask = app(ShutdownCapturingAskQuestion::class);

        foreach ($ask->stream($this->user, 'Question') as $event) {
            if ($event instanceof TextDelta) {
                ($ask->shutdownCallbacks[0])();
                break;
            }
        }

        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
        $this->assertSame(0, $this->user->fresh()?->free_requests_left);
    }

    public function test_the_shutdown_settlement_does_nothing_once_the_answer_is_settled(): void
    {
        Log::spy();
        $ask = app(ShutdownCapturingAskQuestion::class);

        $ask->ask($this->user, 'Question');
        ($ask->shutdownCallbacks[0])();

        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
        Log::shouldNotHaveReceived('warning');
    }

    public function test_a_refund_never_happens_twice_even_if_the_stale_releaser_runs_afterwards(): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, failBefore: AiQueueTimeoutException::full(2)));

        try {
            app(AskQuestion::class)->ask($this->user, 'Question');
        } catch (AiQueueTimeoutException) {
            // attendu
        }

        $this->travel(ReservationPhase::FirstWords->abandonSeconds() + 1)->seconds();

        $this->assertSame(0, app(CreditReservations::class)->releaseStale());
        $this->assertFalse(app(CreditReservations::class)->refund(CreditReservation::query()->sole()));
        $this->assertSame(1, $this->user->fresh()?->free_requests_left);
    }

    public function test_a_stream_never_read_keeps_its_reservation_until_the_stale_releaser_returns_it(): void
    {
        app(AskQuestion::class)->stream($this->user, 'Question');

        $this->assertSame(ReservationStatus::Reserved, CreditReservation::query()->sole()->status);
        $this->assertSame([], $this->log->steps);

        $this->travel(ReservationPhase::Searching->abandonSeconds() + 1)->seconds();
        app(CreditReservations::class)->releaseStale();

        $this->assertSame(1, $this->user->fresh()?->free_requests_left);
    }

    public function test_the_real_steps_are_bound_by_default(): void
    {
        $this->app->forgetInstance(ChunkRetriever::class);
        $this->app->forgetInstance(PromptBuilder::class);
        $this->app->forgetInstance(AnswerGenerator::class);

        $this->assertInstanceOf(AskQuestion::class, app(AskQuestion::class));
        $this->assertInstanceOf(HybridChunkRetriever::class, app(ChunkRetriever::class));
        $this->assertInstanceOf(RagPromptBuilder::class, app(PromptBuilder::class));
        $this->assertInstanceOf(StreamingAnswerGenerator::class, app(AnswerGenerator::class));
    }

    /**
     * @param  callable(): mixed  $ask
     */
    private function assertRefundedAfter(Throwable $failure, callable $ask): void
    {
        try {
            $ask();
            $this->fail('L’erreur aurait dû remonter.');
        } catch (Throwable $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame(1, $this->user->fresh()?->free_requests_left);
    }

    private function recordingReservations(): RecordingReservations
    {
        $reservations = app(RecordingReservations::class);
        $this->app->instance(CreditReservations::class, $reservations);

        return $reservations;
    }

    private function useSteps(
        ?LoggingEmbeddings $embeddings = null,
        ?LoggingRetriever $retriever = null,
        ?LoggingPromptBuilder $prompt = null,
        ?ScriptedAnswerGenerator $generator = null,
    ): void {
        $this->app->instance(EmbeddingGenerator::class, $embeddings ?? new LoggingEmbeddings($this->log, $this->embeddings));
        $this->app->instance(ChunkRetriever::class, $retriever ?? new LoggingRetriever($this->log, [$this->match()]));
        $this->app->instance(PromptBuilder::class, $prompt ?? new LoggingPromptBuilder($this->log));
        $this->app->instance(AnswerGenerator::class, $generator ?? new ScriptedAnswerGenerator($this->log));
    }

    private function match(): ChunkMatch
    {
        return new ChunkMatch(1, 1, 'Note de frais', 0, 'Le plafond des repas est de 25 euros.', 0, 37, null, 0.2);
    }

    private function userWith(int $free = 0): User
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => $free, 'credits_balance' => 0])->save();
        // Un document prêt : sans lui, la question est refusée avant la recherche (tâche 20.5).
        Document::factory()->for($user)->indexed()->create();

        return $user;
    }
}
