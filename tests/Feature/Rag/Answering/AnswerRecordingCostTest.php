<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiTimeoutException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Enums\AiCostStatus;
use App\Enums\AnswerOutcome;
use App\Models\AiPricing;
use App\Models\AiRequest;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use App\Services\AiCostResolver;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\Answering\PromptTokenEstimator;
use App\Services\Rag\ChunkMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\Feature\Rag\Answering\Fakes\LoggingEmbeddings;
use Tests\Feature\Rag\Answering\Fakes\LoggingPromptBuilder;
use Tests\Feature\Rag\Answering\Fakes\LoggingRetriever;
use Tests\Feature\Rag\Answering\Fakes\ScriptedAnswerGenerator;
use Tests\Feature\Rag\Answering\Fakes\StepLog;
use Tests\TestCase;

/**
 * Le coût estimé est calculé et enregistré avec la réponse (tâche 22.1), au prix en vigueur à cet
 * instant. Le faux générateur annonce 10 tokens en entrée et un token de sortie par morceau.
 */
class AnswerRecordingCostTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTION = 'Quel est le plafond des repas ?';

    /** Modèle annoncé par le faux générateur quand il va au bout. */
    private const GENERATED_MODEL = 'scripted';

    private StepLog $log;

    private User $user;

    /** @var list<DocumentChunk> */
    private array $chunks = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.embeddings.query_prefix' => 'search_query:', 'ai.questions.per_minute' => 60]);
        $this->log = new StepLog;
        $this->user = User::factory()->create();
        $this->user->forceFill(['free_requests_left' => 5, 'credits_balance' => 0])->save();

        foreach (range(1, 2) as $number) {
            $document = Document::factory()->for($this->user)->indexed()->create(['title' => "Note {$number}"]);
            $this->chunks[] = DocumentChunk::factory()->for($document)->create(['position' => 0, 'start_offset' => 0, 'end_offset' => 40]);
        }

        $this->useSteps(new ScriptedAnswerGenerator($this->log, ['Le plafond est de 25 € ', '[1].']));
    }

    public function test_a_complete_answer_gets_a_computed_cost_with_the_price_in_effect(): void
    {
        $price = $this->priceFor(self::GENERATED_MODEL, input: 1_000_000, output: 2_000_000);

        app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $request = AiRequest::query()->sole();
        // 10 tokens en entrée à 1 µ€ et 2 tokens en sortie à 2 µ€.
        $this->assertSame(14, $request->estimated_cost_micros);
        $this->assertSame(AiCostStatus::Computed, $request->cost_status);
        $this->assertSame($price->id, $request->ai_pricing_id);
        $this->assertSame(10, $request->input_tokens, 'Les tokens lus dans la réponse restent tels que reçus.');
        $this->assertSame(2, $request->output_tokens);
    }

    public function test_a_later_price_change_never_touches_a_recorded_cost(): void
    {
        $this->priceFor(self::GENERATED_MODEL, input: 1_000_000, output: 2_000_000);
        app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $this->priceFor(self::GENERATED_MODEL, input: 9_000_000, output: 9_000_000, from: now()->addMinute());
        $this->travel(2)->minutes();

        $request = AiRequest::query()->sole()->refresh();
        $this->assertSame(14, $request->estimated_cost_micros);
        $this->assertSame(AiCostStatus::Computed, $request->cost_status);
    }

    public function test_a_model_without_price_still_records_the_answer_with_an_empty_cost_flagged_no_price(): void
    {
        app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $request = AiRequest::query()->sole();
        $this->assertNull($request->estimated_cost_micros);
        $this->assertNull($request->ai_pricing_id);
        $this->assertSame(AiCostStatus::NoPrice, $request->cost_status);
        $this->assertSame(AnswerOutcome::Answered, $request->status);
    }

    public function test_a_stopped_answer_with_text_gets_an_estimated_cost_from_the_text(): void
    {
        $generator = new ScriptedAnswerGenerator($this->log, ['Le plafond ', 'est de 25 € [1].']);
        $this->useSteps($generator);
        $this->priceFor((string) config('ai.llm.model'), input: 1_000_000, output: 2_000_000);

        foreach (app(AskQuestion::class)->stream($this->user, self::QUESTION) as $event) {
            if ($event instanceof TextDelta) {
                break;
            }
        }

        $request = AiRequest::query()->sole();
        $expected = $generator->received->estimatedPromptTokens + 2 * (new PromptTokenEstimator)->forText('Le plafond ');
        $this->assertSame(AnswerOutcome::StoppedAfterText, $request->status);
        $this->assertSame(AiCostStatus::Estimated, $request->cost_status);
        $this->assertSame($expected, $request->estimated_cost_micros);
        $this->assertGreaterThan(0, $expected);
        $this->assertNull($request->input_tokens, 'Un token estimé n\'est jamais écrit comme un token lu.');
        $this->assertNull($request->output_tokens);
    }

    public function test_a_failed_answer_without_any_text_has_no_cost(): void
    {
        $failure = AiTimeoutException::totalDurationExceeded('ollama');
        $this->useSteps(new ScriptedAnswerGenerator($this->log, failBefore: $failure));
        $this->priceFor((string) config('ai.llm.model'), input: 1_000_000, output: 2_000_000);

        try {
            app(AskQuestion::class)->ask($this->user, self::QUESTION);
        } catch (AiTimeoutException) {
        }

        $request = AiRequest::query()->sole();
        $this->assertSame(AnswerOutcome::Failed, $request->status);
        $this->assertNull($request->estimated_cost_micros);
        $this->assertSame(AiCostStatus::NoTokens, $request->cost_status);
    }

    public function test_a_failure_while_computing_the_cost_never_loses_the_answer(): void
    {
        Exceptions::fake();
        $this->mock(AiCostResolver::class, function ($mock): void {
            $mock->shouldReceive('resolve')->andThrow(new RuntimeException('grille illisible'));
        });

        $context = app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $request = AiRequest::query()->sole();
        $this->assertNull($request->estimated_cost_micros);
        $this->assertNull($request->cost_status);
        $this->assertSame(AnswerOutcome::Answered, $request->status);
        $this->assertNotNull($context->answerMessageId);
        Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'grille illisible');
    }

    public function test_embeddings_are_never_counted_one_question_is_one_request_line(): void
    {
        $this->priceFor(self::GENERATED_MODEL, input: 1_000_000, output: 2_000_000);

        app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $this->assertSame(1, AiRequest::query()->count());
        $this->assertSame([self::GENERATED_MODEL], AiRequest::query()->pluck('model')->all());
    }

    private function priceFor(string $model, int $input, int $output, ?Carbon $from = null): AiPricing
    {
        return AiPricing::factory()->create([
            'model' => $model,
            'input_price_micros' => $input,
            'output_price_micros' => $output,
            'effective_from' => $from ?? Carbon::parse('2026-01-01', 'UTC'),
        ]);
    }

    private function useSteps(ScriptedAnswerGenerator $generator): void
    {
        $this->app->instance(EmbeddingGenerator::class, new LoggingEmbeddings($this->log, new FakeEmbeddingGenerator((int) config('ai.embeddings.dim'))));
        $this->app->instance(ChunkRetriever::class, new LoggingRetriever($this->log, array_map(fn (DocumentChunk $chunk): ChunkMatch => new ChunkMatch(
            $chunk->id,
            $chunk->document_id,
            $chunk->document->title,
            $chunk->position,
            $chunk->content,
            $chunk->start_offset,
            $chunk->end_offset,
            null,
            0.2,
        ), $this->chunks)));
        $this->app->instance(PromptBuilder::class, new LoggingPromptBuilder($this->log));
        $this->app->instance(AnswerGenerator::class, $generator);
    }
}
