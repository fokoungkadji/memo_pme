<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Enums\AnswerOutcome;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\ReservationStatus;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\Events\AnswerEvent;
use App\Services\Rag\Answering\Events\AnswerTextCorrected;
use App\Services\Rag\Answering\Events\SourcesCited;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\ChunkMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Rag\Answering\Fakes\LoggingEmbeddings;
use Tests\Feature\Rag\Answering\Fakes\LoggingPromptBuilder;
use Tests\Feature\Rag\Answering\Fakes\LoggingRetriever;
use Tests\Feature\Rag\Answering\Fakes\ScriptedAnswerGenerator;
use Tests\Feature\Rag\Answering\Fakes\StepLog;
use Tests\TestCase;

/**
 * Nettoyage des réponses dans le flux (tâche 20.7) : le texte enregistré et les citations lues sont ceux
 * du texte nettoyé, et AnswerTextCorrected n'est émis que si le texte final diffère du texte diffusé
 * (une réponse sans défaut ne clignote jamais). Aucune phrase de refus n'est retirée.
 */
class AnswerCleanupFlowTest extends TestCase
{
    use RefreshDatabase;

    private StepLog $log;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.questions.per_minute' => 60]);
        $this->log = new StepLog;
        $this->user = User::factory()->create();
        $this->user->forceFill(['free_requests_left' => 5, 'credits_balance' => 0])->save();
    }

    public function test_leaked_prompt_structure_is_removed_from_the_displayed_and_the_recorded_text(): void
    {
        $this->useGenerator(['Le plafond est de 28 € [1].', ' extrait n="1" document="Note de frais 1" ', 'date="1er mars 2026"']);

        [$events, $context] = $this->ask();

        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertSame('Le plafond est de 28 € [1].', $context->answerText);
        $corrected = $this->eventsOf($events, AnswerTextCorrected::class);
        $this->assertCount(1, $corrected);
        $this->assertSame('Le plafond est de 28 € [1].', $corrected[0]->text);
        $this->assertStringContainsString('extrait n=', $this->streamedText($events), 'Le texte brut a bien été diffusé avant la correction.');

        $answer = $this->assistantMessage();
        $this->assertSame('Le plafond est de 28 € [1].', $answer->content);
        $this->assertSame(MessageStatus::Completed, $answer->status);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
    }

    public function test_citations_are_read_from_the_cleaned_text(): void
    {
        $this->useGenerator(['Selon la note [1] ', '<extrait n="2"> ', 'et la note [3].']);

        [$events] = $this->ask();

        $cited = $this->eventsOf($events, SourcesCited::class);
        $this->assertCount(1, $cited);
        $this->assertSame([1, 3], array_map(fn ($source): int => $source->number, $cited[0]->sources));
        $this->assertSame([1, 3], MessageSource::query()->where('cited', true)->orderBy('citation_number')->pluck('citation_number')->all());
        $this->assertSame('Selon la note [1] et la note [3].', $this->assistantMessage()->content);
    }

    public function test_a_clean_answer_emits_no_correction_and_is_recorded_as_streamed(): void
    {
        $this->useGenerator(['Le plafond est de 28 € ', 'par personne [1].']);

        [$events, $context] = $this->ask();

        $this->assertSame([], $this->eventsOf($events, AnswerTextCorrected::class));
        $this->assertSame('Le plafond est de 28 € par personne [1].', $this->streamedText($events));
        $this->assertSame('Le plafond est de 28 € par personne [1].', $context->answerText);
        $this->assertSame('Le plafond est de 28 € par personne [1].', $this->assistantMessage()->content);
    }

    public function test_a_trailing_refusal_with_a_topic_is_kept_and_does_not_trigger_a_correction(): void
    {
        $text = "Le plafond des repas est de 28 € [1].\n\nJe ne trouve pas d'information sur les nuitées.";
        $this->useGenerator([$text]);

        [$events, $context] = $this->ask();

        $this->assertSame([], $this->eventsOf($events, AnswerTextCorrected::class));
        $this->assertSame($text, $context->answerText);
        $this->assertSame($text, $this->assistantMessage()->content);
    }

    public function test_the_exact_phrase_and_a_leak_are_both_removed_in_a_single_correction(): void
    {
        $this->useGenerator(['Le plafond est de 28 € [1]. date="1er mars 2026"', "\n\n", 'Je ne trouve pas cette information dans vos documents.']);

        [$events, $context] = $this->ask();

        $corrected = $this->eventsOf($events, AnswerTextCorrected::class);
        $this->assertCount(1, $corrected);
        $this->assertSame('Le plafond est de 28 € [1].', $corrected[0]->text);
        $this->assertSame('Le plafond est de 28 € [1].', $context->answerText);
        $this->assertSame('Le plafond est de 28 € [1].', $this->assistantMessage()->content);
    }

    public function test_an_answer_made_only_of_leaked_structure_is_an_empty_answer_and_the_request_is_refunded(): void
    {
        $this->useGenerator(['<extrait n="1" ', 'document="Note de frais 1">']);

        [, $context] = $this->ask();

        $this->assertSame(AnswerOutcome::EmptyAnswer, $context->outcome);
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame(5, $this->user->refresh()->free_requests_left);
    }

    public function test_a_stopped_answer_is_recorded_without_the_leaked_structure(): void
    {
        $this->useGenerator(['Le plafond est de 28 € [1]. ', 'extrait n="1" ', 'document="Note de frais 1"']);

        $stream = app(AskQuestion::class)->stream($this->user, 'Quel est le plafond des repas ?');
        $shown = '';

        foreach ($stream as $event) {
            if ($event instanceof TextDelta) {
                $shown .= $event->text;

                if (str_contains($shown, 'extrait n=')) {
                    break;
                }
            }
        }

        $this->assertStringContainsString('extrait n=', $shown, 'Le texte brut a bien été montré avant l’arrêt.');
        unset($stream);
        gc_collect_cycles();

        $answer = $this->assistantMessage();
        $this->assertSame('Le plafond est de 28 € [1].', $answer->content);
        $this->assertTrue(MessageSource::query()->where('citation_number', 1)->sole()->cited);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
    }

    public function test_an_interrupted_answer_is_recorded_without_the_leaked_structure(): void
    {
        $failure = AiStreamInterruptedException::after('x', AiTimeoutException::waitingForResponse('ollama'));
        $this->useGenerator(['Le plafond est de 28 € [1]. ', 'date="1er mars 2026" ', 'suite'], failAfterChunk: 2, failure: $failure);

        try {
            $this->ask();
            $this->fail('L’erreur aurait dû remonter.');
        } catch (AiStreamInterruptedException) {
            // attendu
        }

        $this->assertSame('Le plafond est de 28 € [1].', $this->assistantMessage()->content);
    }

    /**
     * @param  list<string>  $parts
     */
    private function useGenerator(array $parts, ?int $failAfterChunk = null, ?\Throwable $failure = null): void
    {
        $chunks = $this->readyChunks(3);
        $matches = array_map(fn (DocumentChunk $chunk): ChunkMatch => new ChunkMatch(
            $chunk->id,
            $chunk->document_id,
            $chunk->document->title,
            $chunk->position,
            $chunk->content,
            $chunk->start_offset,
            $chunk->end_offset,
            null,
            0.2,
        ), $chunks);

        $this->app->instance(EmbeddingGenerator::class, new LoggingEmbeddings($this->log, new FakeEmbeddingGenerator((int) config('ai.embeddings.dim'))));
        $this->app->instance(ChunkRetriever::class, new LoggingRetriever($this->log, $matches));
        $this->app->instance(PromptBuilder::class, new LoggingPromptBuilder($this->log));
        $this->app->instance(AnswerGenerator::class, new ScriptedAnswerGenerator($this->log, $parts, failAfterChunk: $failAfterChunk, failure: $failure));
    }

    /**
     * @return list<DocumentChunk>
     */
    private function readyChunks(int $count): array
    {
        $chunks = [];

        foreach (range(1, $count) as $number) {
            $document = Document::factory()->for($this->user)->indexed()->create(['title' => "Note de frais {$number}"]);
            $chunks[] = DocumentChunk::factory()->for($document)->create([
                'position' => 0,
                'content' => "Le plafond des repas de la note {$number} est de 25 €.",
                'start_offset' => 10 * $number,
                'end_offset' => 10 * $number + 50,
            ]);
        }

        return $chunks;
    }

    /**
     * @return array{list<AnswerEvent>, AnswerContext}
     */
    private function ask(): array
    {
        $stream = app(AskQuestion::class)->stream($this->user, 'Quel est le plafond des repas ?');
        $events = [];

        foreach ($stream as $event) {
            $events[] = $event;
        }

        return [$events, $stream->getReturn()];
    }

    /**
     * @template T of AnswerEvent
     *
     * @param  list<AnswerEvent>  $events
     * @param  class-string<T>  $class
     * @return list<T>
     */
    private function eventsOf(array $events, string $class): array
    {
        return array_values(array_filter($events, fn (AnswerEvent $event): bool => $event instanceof $class));
    }

    /**
     * @param  list<AnswerEvent>  $events
     */
    private function streamedText(array $events): string
    {
        return implode('', array_map(fn (TextDelta $delta): string => $delta->text, $this->eventsOf($events, TextDelta::class)));
    }

    private function assistantMessage(): Message
    {
        return Message::query()->where('role', MessageRole::Assistant)->sole();
    }
}
