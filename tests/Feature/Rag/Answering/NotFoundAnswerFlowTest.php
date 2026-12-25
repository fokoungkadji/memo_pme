<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Enums\ActivityAction;
use App\Enums\AnswerOutcome;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\NoSourcesReason;
use App\Enums\ReservationStatus;
use App\Models\ActivityLog;
use App\Models\AiRequest;
use App\Models\Conversation;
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
use App\Services\Rag\Answering\Events\NotFoundAnswered;
use App\Services\Rag\Answering\Events\SourcesCited;
use App\Services\Rag\Answering\Events\SourcesFound;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\Answering\RagPromptBuilder;
use App\Services\Rag\ChunkMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Rag\Answering\Fakes\LoggingEmbeddings;
use Tests\Feature\Rag\Answering\Fakes\LoggingPromptBuilder;
use Tests\Feature\Rag\Answering\Fakes\LoggingRetriever;
use Tests\Feature\Rag\Answering\Fakes\ScriptedAnswerGenerator;
use Tests\Feature\Rag\Answering\Fakes\StepLog;
use Tests\TestCase;

/**
 * Réponse « je ne trouve pas » (tâche 20.5) : les cas sans extrait (le modèle n'est pas appelé), la
 * phrase du modèle reconnue seulement si elle est la réponse entière, la phrase finale retirée, le
 * statut enregistré, la requête rendue, aucun extrait gardé.
 */
class NotFoundAnswerFlowTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTION = 'Quel est le plafond des repas ?';

    private StepLog $log;

    private User $user;

    /** @var list<DocumentChunk> */
    private array $chunks = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.questions.per_minute' => 60]);
        $this->log = new StepLog;
        $this->user = User::factory()->create();
        $this->user->forceFill(['free_requests_left' => 5, 'credits_balance' => 0])->save();
    }

    /**
     * @return array<string, array{NoSourcesReason}>
     */
    public static function reasonsWithoutModel(): array
    {
        return [
            'aucun document' => [NoSourcesReason::NoDocuments],
            'documents en préparation' => [NoSourcesReason::DocumentsPreparing],
            'documents inutilisables' => [NoSourcesReason::DocumentsUnusable],
        ];
    }

    #[DataProvider('reasonsWithoutModel')]
    public function test_without_a_ready_document_the_model_and_the_embedding_are_not_called_and_the_request_is_refunded(NoSourcesReason $reason): void
    {
        $this->documentsFor($reason);
        $this->useSteps();

        [$events, $context] = $this->ask();

        $this->assertSame([], $this->log->steps, 'Ni embedding, ni recherche, ni génération.');
        $this->assertSame(AnswerOutcome::NoSources, $context->outcome);
        $this->assertSame($reason->message(), $context->answerText);
        $this->assertSame([], $this->eventsOf($events, TextDelta::class));
        $notFound = $this->eventsOf($events, NotFoundAnswered::class);
        $this->assertCount(1, $notFound);
        $this->assertSame($reason, $notFound[0]->reason);
        $this->assertSame($reason->message(), $notFound[0]->text);

        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame(5, $this->user->refresh()->free_requests_left);

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::NotFound, $answer->status);
        $this->assertSame($reason->message(), $answer->content);
        $this->assertNull($answer->error_message);
        $this->assertSame($context->answerMessageId, $answer->id);
        $this->assertSame(0, MessageSource::query()->count());
        $this->assertSame(0, AiRequest::query()->count(), 'Aucune requête IA : le modèle n’a pas été appelé.');
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AiRequest->value)->count());
    }

    public function test_the_three_messages_say_what_to_do(): void
    {
        $this->assertSame('Vous n’avez encore aucun document. Déposez-en depuis la page Documents pour poser vos questions.', NoSourcesReason::NoDocuments->message());
        $this->assertSame('Vos documents sont en cours de préparation, réessayez dans quelques instants.', NoSourcesReason::DocumentsPreparing->message());
        $this->assertSame('Aucun de vos documents n’a pu être préparé. Ouvrez la page Documents pour voir ce qui a échoué.', NoSourcesReason::DocumentsUnusable->message());
        $this->assertSame(RagPromptBuilder::NOT_FOUND_ANSWER, NoSourcesReason::NothingFound->message());
    }

    public function test_ready_documents_but_no_passage_found_does_not_call_the_model_and_refunds_the_request(): void
    {
        $this->chunks = $this->readyChunks(2);
        $this->useSteps(retriever: new LoggingRetriever($this->log, []));

        [$events, $context] = $this->ask();

        $this->assertSame(['embed', 'retrieve'], $this->log->steps, 'La recherche a eu lieu, pas la génération.');
        $this->assertSame(AnswerOutcome::NoSources, $context->outcome);
        $this->assertSame(NoSourcesReason::NothingFound, $this->eventsOf($events, NotFoundAnswered::class)[0]->reason);
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame(MessageStatus::NotFound, $this->assistantMessage()->status);
        $this->assertSame(RagPromptBuilder::NOT_FOUND_ANSWER, $this->assistantMessage()->content);
        $this->assertSame(0, AiRequest::query()->count());
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AiRequest->value)->count());
    }

    public function test_one_ready_document_is_enough_even_next_to_documents_in_preparation_or_failed(): void
    {
        $this->chunks = $this->readyChunks(1);
        $this->document(ExtractionStatus::Processing, IndexingStatus::Pending);
        $this->document(ExtractionStatus::Completed, IndexingStatus::Processing);
        $this->document(ExtractionStatus::Failed, IndexingStatus::Pending);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Le plafond est de 25 € [1].']));

        [, $context] = $this->ask();

        $this->assertSame(['embed', 'retrieve', 'prompt', 'generate'], $this->log->steps, 'La recherche se fait sur les documents prêts.');
        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
    }

    public function test_an_answer_that_is_exactly_the_phrase_is_not_found_refunded_and_without_sources(): void
    {
        $this->chunks = $this->readyChunks(3);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Je ne trouve pas', ' cette information', ' dans vos documents.']));

        [$events, $context] = $this->ask();

        $this->assertSame([], $this->eventsOf($events, TextDelta::class), 'Une phrase retenue n’est jamais diffusée : l’événement final la remplace.');
        $notFound = $this->eventsOf($events, NotFoundAnswered::class);
        $this->assertCount(1, $notFound);
        $this->assertNull($notFound[0]->reason);
        $this->assertSame(RagPromptBuilder::NOT_FOUND_ANSWER, $notFound[0]->text);
        $this->assertSame([], $this->eventsOf($events, SourcesCited::class));

        $this->assertSame(AnswerOutcome::NotFound, $context->outcome);
        $this->assertSame(RagPromptBuilder::NOT_FOUND_ANSWER, $context->answerText);
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame(5, $this->user->refresh()->free_requests_left);

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::NotFound, $answer->status);
        $this->assertSame(RagPromptBuilder::NOT_FOUND_ANSWER, $answer->content);
        $this->assertSame(0, MessageSource::query()->count(), 'Aucun extrait gardé pour une réponse « introuvable ».');
    }

    public function test_the_tokens_of_a_not_found_answer_stay_in_ai_requests_for_cost_tracking(): void
    {
        $this->chunks = $this->readyChunks(2);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Je ne trouve pas cette information dans vos documents.']));

        $this->ask();

        $request = AiRequest::query()->sole();
        $this->assertSame(AnswerOutcome::NotFound, $request->status);
        $this->assertSame(10, $request->input_tokens);
        $this->assertSame(1, $request->output_tokens);
        $this->assertSame($this->assistantMessage()->id, $request->message_id);
        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::AiRequest->value)->count(), 'Le modèle a travaillé : la ligne ai.request existe.');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function phrasesWithOtherPunctuation(): array
    {
        return [
            'majuscules' => ['JE NE TROUVE PAS CETTE INFORMATION DANS VOS DOCUMENTS.'],
            'sans point' => ['Je ne trouve pas cette information dans vos documents'],
            'guillemets' => ["«\u{00A0}Je ne trouve pas cette information dans vos documents.\u{00A0}»"],
            'retours à la ligne' => ["\nJe ne trouve pas cette information dans vos documents !\n\n"],
        ];
    }

    #[DataProvider('phrasesWithOtherPunctuation')]
    public function test_the_phrase_is_recognised_whatever_the_punctuation_or_the_case(string $text): void
    {
        $this->chunks = $this->readyChunks(2);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, [$text]));

        [, $context] = $this->ask();

        $this->assertSame(AnswerOutcome::NotFound, $context->outcome);
        $this->assertSame(RagPromptBuilder::NOT_FOUND_ANSWER, $this->assistantMessage()->content);
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
    }

    public function test_a_phrase_in_the_middle_of_a_real_answer_is_not_a_not_found_answer(): void
    {
        $this->chunks = $this->readyChunks(3);
        $parts = ['Le plafond est de 25 € [1]. ', 'Je ne trouve pas cette information dans vos documents. ', 'Voir la note [2].'];
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, $parts));

        [$events, $context] = $this->ask();

        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertSame(implode('', $parts), $this->streamedText($events));
        $this->assertSame([], $this->eventsOf($events, NotFoundAnswered::class));
        $this->assertSame(implode('', $parts), $this->assistantMessage()->content);
        $this->assertSame(MessageStatus::Completed, $this->assistantMessage()->status);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
        $this->assertSame(3, MessageSource::query()->count());
    }

    public function test_a_real_answer_that_starts_like_the_phrase_is_streamed_whole_without_losing_a_character(): void
    {
        $this->chunks = $this->readyChunks(2);
        $parts = ['Je ne', ' trouve pas', ' de date précise,', ' mais le devis', ' indique le 3 mars [1].'];
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, $parts));

        [$events, $context] = $this->ask();

        $this->assertSame(implode('', $parts), $this->streamedText($events));
        $this->assertSame('Je ne trouve pas de date précise, mais le devis indique le 3 mars [1].', $context->answerText);
        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertSame([], $this->eventsOf($events, NotFoundAnswered::class));
        $this->assertSame([], $this->eventsOf($events, AnswerTextCorrected::class));
        $this->assertSame($context->answerText, $this->assistantMessage()->content);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
    }

    public function test_a_stream_that_ends_while_holding_the_beginning_still_delivers_it(): void
    {
        $this->chunks = $this->readyChunks(2);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Je ne', ' trouve']));

        [$events, $context] = $this->ask();

        $this->assertSame('Je ne trouve', $this->streamedText($events));
        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
    }

    public function test_a_real_answer_followed_by_the_phrase_keeps_the_answer_and_drops_the_phrase(): void
    {
        $this->chunks = $this->readyChunks(3);
        $parts = ['Le plafond est de 28 € par personne [1].', "\n\n", 'Je ne trouve pas cette information dans vos documents.'];
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, $parts));

        [$events, $context] = $this->ask();

        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertSame('Le plafond est de 28 € par personne [1].', $context->answerText);
        $corrected = $this->eventsOf($events, AnswerTextCorrected::class);
        $this->assertCount(1, $corrected, 'Le texte déjà diffusé est remplacé par l’événement final.');
        $this->assertSame('Le plafond est de 28 € par personne [1].', $corrected[0]->text);
        $this->assertSame([], $this->eventsOf($events, NotFoundAnswered::class));

        $answer = $this->assistantMessage();
        $this->assertSame('Le plafond est de 28 € par personne [1].', $answer->content);
        $this->assertSame(MessageStatus::Completed, $answer->status);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
        $this->assertTrue(MessageSource::query()->where('citation_number', 1)->sole()->cited);
        $cited = $this->eventsOf($events, SourcesCited::class);
        $this->assertCount(1, $cited);
        $this->assertSame([1], array_map(fn ($source): int => $source->number, $cited[0]->sources));
    }

    public function test_an_error_while_the_beginning_is_held_records_only_what_was_shown_and_refunds(): void
    {
        $this->chunks = $this->readyChunks(2);
        $failure = AiStreamInterruptedException::after('Je ne', AiTimeoutException::waitingForResponse('ollama'));
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Je ne', ' trouve'], failAfterChunk: 1, failure: $failure));

        try {
            $this->ask();
            $this->fail('L’erreur aurait dû remonter.');
        } catch (AiStreamInterruptedException) {
            // attendu
        }

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Failed, $answer->status, 'Rien n’a été montré : la réponse est échouée, pas interrompue.');
        $this->assertSame('', $answer->content);
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertNull(AiRequest::query()->sole()->first_token_ms, 'Le premier mot est celui que l’utilisateur voit.');
    }

    public function test_stopping_while_the_beginning_is_held_returns_the_request_because_nothing_was_shown(): void
    {
        $this->chunks = $this->readyChunks(2);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Je ne', ' trouve', ' pas']));

        $stream = app(AskQuestion::class)->stream($this->user, self::QUESTION);

        foreach ($stream as $event) {
            if ($event instanceof SourcesFound) {
                break;
            }
        }

        unset($stream);
        gc_collect_cycles();

        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame(MessageStatus::Stopped, $this->assistantMessage()->status);
    }

    public function test_the_first_word_time_is_the_time_of_the_first_word_shown(): void
    {
        $this->chunks = $this->readyChunks(2);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Je ne trouve pas de date précise [1].']));

        $this->ask();

        $this->assertNotNull(AiRequest::query()->sole()->first_token_ms);
    }

    public function test_a_label_before_the_phrase_is_ignored_but_any_other_introduction_is_kept(): void
    {
        $this->chunks = $this->readyChunks(2);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Pour la date du contrat : Je ne trouve pas cette information dans vos documents.']));

        [, $context] = $this->ask();

        $this->assertSame(AnswerOutcome::Answered, $context->outcome, 'Seule la réponse entière compte : une introduction n’est pas un libellé.');
        $this->assertSame('Pour la date du contrat :', $context->answerText);
    }

    public function test_an_other_wording_of_the_refusal_is_not_recognised(): void
    {
        $this->chunks = $this->readyChunks(2);
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Les extraits ne contiennent pas cette information.']));

        [, $context] = $this->ask();

        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertSame(MessageStatus::Completed, $this->assistantMessage()->status);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
    }

    public function test_a_not_found_answer_in_an_existing_conversation_is_recorded_there(): void
    {
        $this->chunks = $this->readyChunks(2);
        $conversation = Conversation::factory()->for($this->user)->create();
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, [RagPromptBuilder::NOT_FOUND_ANSWER]));

        app(AskQuestion::class)->ask($this->user, self::QUESTION, conversationId: $conversation->id);

        $this->assertSame($conversation->id, $this->assistantMessage()->conversation_id);
    }

    /**
     * @return array{list<AnswerEvent>, AnswerContext}
     */
    private function ask(): array
    {
        $stream = app(AskQuestion::class)->stream($this->user, self::QUESTION);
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

    private function documentsFor(NoSourcesReason $reason): void
    {
        match ($reason) {
            NoSourcesReason::DocumentsPreparing => $this->document(ExtractionStatus::Completed, IndexingStatus::Processing),
            NoSourcesReason::DocumentsUnusable => $this->document(ExtractionStatus::Failed, IndexingStatus::Pending),
            default => null,
        };
    }

    private function document(ExtractionStatus $extraction, IndexingStatus $indexing): Document
    {
        $document = Document::factory()->for($this->user)->create();
        $document->forceFill(['extraction_status' => $extraction, 'indexing_status' => $indexing])->save();

        return $document;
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

    private function useSteps(?LoggingRetriever $retriever = null, ?ScriptedAnswerGenerator $generator = null): void
    {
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
        ), $this->chunks);

        $this->app->instance(EmbeddingGenerator::class, new LoggingEmbeddings($this->log, new FakeEmbeddingGenerator((int) config('ai.embeddings.dim'))));
        $this->app->instance(ChunkRetriever::class, $retriever ?? new LoggingRetriever($this->log, $matches));
        $this->app->instance(PromptBuilder::class, new LoggingPromptBuilder($this->log));
        $this->app->instance(AnswerGenerator::class, $generator ?? new ScriptedAnswerGenerator($this->log));
    }
}
