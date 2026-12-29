<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Enums\AnswerOutcome;
use App\Enums\AnswerStage;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\ReservationStatus;
use App\Enums\SourceAvailability;
use App\Models\ActivityLog;
use App\Models\AiRequest;
use App\Models\Conversation;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\User;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\AskQuestionErrorMessage;
use App\Services\Rag\Answering\CitedSource;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\Events\QuestionSaved;
use App\Services\Rag\Answering\Events\SourcesCited;
use App\Services\Rag\Answering\Events\SourcesFound;
use App\Services\Rag\Answering\Events\StageReached;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\ChunkMatch;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Rag\Answering\Fakes\LoggingEmbeddings;
use Tests\Feature\Rag\Answering\Fakes\LoggingPromptBuilder;
use Tests\Feature\Rag\Answering\Fakes\LoggingRetriever;
use Tests\Feature\Rag\Answering\Fakes\ScriptedAnswerGenerator;
use Tests\Feature\Rag\Answering\Fakes\ShutdownCapturingAskQuestion;
use Tests\Feature\Rag\Answering\Fakes\StepLog;
use Tests\TestCase;
use Throwable;

/**
 * Enregistrement d'une réponse (tâche 20.4) : conversation, messages, sources citées, requête IA,
 * journal, statut, réservation de requête. Les faux fournisseurs remplacent l'IA.
 */
class AnswerRecordingTest extends TestCase
{
    use RefreshDatabase;

    private const QUESTION = 'Quel est le plafond des repas ?';

    private StepLog $log;

    private FakeEmbeddingGenerator $embeddings;

    private User $user;

    /** @var list<DocumentChunk> */
    private array $chunks = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.embeddings.query_prefix' => 'search_query:', 'ai.questions.per_minute' => 60]);
        $this->log = new StepLog;
        $this->embeddings = new FakeEmbeddingGenerator((int) config('ai.embeddings.dim'));
        $this->user = $this->userWith(free: 5);
        $this->chunks = $this->createChunks($this->user, 3);
        $this->useSteps();
    }

    public function test_a_complete_answer_is_recorded_with_everything_around_it(): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Le plafond est de 25 € ', '[1].']));

        $context = app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $conversation = Conversation::query()->sole();
        $this->assertSame($this->user->id, $conversation->user_id);
        $this->assertSame(self::QUESTION, $conversation->title);
        $this->assertSame($conversation->id, $context->conversationId);

        $messages = $conversation->messages()->orderBy('id')->get();
        $this->assertCount(2, $messages);
        [$question, $answer] = [$messages[0], $messages[1]];
        $this->assertSame(MessageRole::User, $question->role);
        $this->assertSame(self::QUESTION, $question->content);
        $this->assertNull($question->status);
        $this->assertSame(MessageRole::Assistant, $answer->role);
        $this->assertSame('Le plafond est de 25 € [1].', $answer->content);
        $this->assertSame(MessageStatus::Completed, $answer->status);
        $this->assertNull($answer->error_message);
        $this->assertSame($context->reservation->id, $answer->credit_reservation_id);
        $this->assertSame($answer->id, $context->answerMessageId);

        $sources = $answer->sources()->get();
        $this->assertCount(3, $sources, 'Tous les extraits envoyés sont gardés, cités ou non.');
        $first = $sources[0];
        $this->assertSame(1, $first->citation_number);
        $this->assertTrue($first->cited);
        $this->assertSame($this->chunks[0]->id, $first->document_chunk_id);
        $this->assertSame($this->chunks[0]->document_id, $first->document_id);
        $this->assertSame($this->chunks[0]->document->title, $first->document_title);
        $this->assertSame($this->chunks[0]->start_offset, $first->start_offset);
        $this->assertSame($this->chunks[0]->end_offset, $first->end_offset);
        $this->assertEqualsWithDelta(0.2, $first->score, 0.0001);
        $this->assertSame([false, false], [$sources[1]->cited, $sources[2]->cited]);
        $this->assertSame(SourceAvailability::Available, $first->availability());

        $request = AiRequest::query()->sole();
        $this->assertSame($this->user->id, $request->user_id);
        $this->assertSame($answer->id, $request->message_id);
        $this->assertSame('scripted', $request->model);
        $this->assertSame(10, $request->input_tokens);
        $this->assertSame(2, $request->output_tokens);
        $this->assertNull($request->estimated_cost_micros, 'Le modèle « scripted » n’a pas de prix : le coût reste vide (voir AnswerRecordingCostTest).');
        $this->assertSame(AnswerOutcome::Answered, $request->status);
        $this->assertNotNull($request->duration_ms);
        $this->assertNotNull($request->first_token_ms);
        $this->assertLessThanOrEqual($request->duration_ms, $request->first_token_ms);
        $this->assertSame(0, $request->invalid_citations);

        $this->assertSame(1, ActivityLog::query()->where('action', 'ai.request')->where('user_id', $this->user->id)->count());
    }

    public function test_the_stream_gives_the_saved_question_then_the_text_then_the_cited_sources(): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Voir ', '[2].']));

        $events = iterator_to_array(app(AskQuestion::class)->stream($this->user, self::QUESTION), false);

        $conversation = Conversation::query()->sole();
        $questionMessage = $conversation->messages()->where('role', MessageRole::User)->sole();
        $this->assertEquals([
            new QuestionSaved($conversation->id, $questionMessage->id),
            new StageReached(AnswerStage::Searching),
            new SourcesFound($this->sentMatches()),
            new StageReached(AnswerStage::Generating),
            new TextDelta('Voir '),
            new TextDelta('[2].'),
            new SourcesCited([$this->citedSource(2)]),
        ], $events);
    }

    /**
     * @return array<string, array{string, list<int>}>
     */
    public static function citationFormats(): array
    {
        return [
            '[1]' => ['Plafond de 25 € [1].', [1]],
            '[1][2]' => ['Plafond de 25 € [1][2].', [1, 2]],
            '[1, 2]' => ['Plafond de 25 € [1, 2].', [1, 2]],
            '[1-3]' => ['Plafond de 25 € [1-3].', [1, 2, 3]],
            'bloc de code ignoré' => ["Plafond [3].\n```\nt[1] = t[2];\n```", [3]],
        ];
    }

    /**
     * @param  list<int>  $expected
     */
    #[DataProvider('citationFormats')]
    public function test_the_sources_kept_as_cited_are_the_ones_the_answer_cites(string $answer, array $expected): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, [$answer]));

        app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $cited = MessageSource::query()->cited()->orderBy('citation_number')->pluck('citation_number')->map(fn ($number): int => (int) $number)->all();
        $this->assertSame($expected, $cited);
        $this->assertSame(3, MessageSource::query()->count());
    }

    public function test_an_invented_citation_is_ignored_counted_and_never_an_error(): void
    {
        $logged = $this->captureLogs();
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Vrai [1], inventé [9], inventé [0].']));

        $context = app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertSame([1], MessageSource::query()->cited()->pluck('citation_number')->map(fn ($number): int => (int) $number)->all());
        $request = AiRequest::query()->sole();
        $this->assertSame(2, $request->invalid_citations);
        $this->assertNull($this->assistantMessage()->error_message);
        $notices = array_values(array_filter($logged(), fn (MessageLogged $event): bool => $event->level === 'notice'));
        $this->assertCount(1, $notices);
        $this->assertSame(2, $notices[0]->context['invalid_citations']);
    }

    public function test_an_answer_that_cites_nothing_keeps_every_excerpt_as_consulted_only(): void
    {
        $events = iterator_to_array(app(AskQuestion::class)->stream($this->user, self::QUESTION), false);

        $this->assertSame(MessageStatus::Completed, $this->assistantMessage()->status);
        $this->assertSame(0, MessageSource::query()->cited()->count());
        $this->assertSame(3, MessageSource::query()->count());
        $this->assertEquals(new SourcesCited([]), $events[array_key_last($events)]);
    }

    public function test_an_answer_whose_excerpts_were_all_dropped_by_the_budget_is_recorded_without_sources(): void
    {
        // Sans aucun passage trouvé, la question n'arrive plus au modèle (tâche 20.5) : seul un budget de
        // tokens qui écarte tous les morceaux donne encore une réponse sans extrait.
        $this->app->instance(PromptBuilder::class, new LoggingPromptBuilder($this->log, keep: 0));

        $context = app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertSame(0, MessageSource::query()->count());
        $this->assertSame(MessageStatus::Completed, $this->assistantMessage()->status);
    }

    public function test_an_interrupted_answer_keeps_its_partial_text_and_returns_the_request(): void
    {
        $failure = AiStreamInterruptedException::after('Le plafond ', AiTimeoutException::waitingForResponse('ollama'));
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Le plafond ', 'est de 25 €.'], failAfterChunk: 1, failure: $failure));

        $this->assertThrowsFailure($failure);

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Interrupted, $answer->status);
        $this->assertSame('Le plafond ', $answer->content);
        $this->assertSame(AskQuestionErrorMessage::for($failure), $answer->error_message);
        $this->assertStringNotContainsStringIgnoringCase('ollama', (string) $answer->error_message);
        $this->assertSame(3, $answer->sources()->count(), 'Du texte a été montré : les extraits consultés restent.');
        $request = AiRequest::query()->sole();
        $this->assertSame(AnswerOutcome::Interrupted, $request->status);
        $this->assertNotNull($request->first_token_ms);
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
    }

    /**
     * @return array<string, array{Throwable}>
     */
    public static function failuresBeforeAnyText(): array
    {
        return [
            'file pleine' => [AiQueueTimeoutException::full(2)],
            'modèle indisponible' => [AiProviderUnavailableException::circuitOpen('ollama')],
            'délai dépassé' => [AiTimeoutException::totalDurationExceeded('ollama')],
        ];
    }

    #[DataProvider('failuresBeforeAnyText')]
    public function test_a_failed_answer_keeps_the_question_and_a_french_message_without_technical_detail(Throwable $failure): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, failBefore: $failure));

        $this->assertThrowsFailure($failure);

        $conversation = Conversation::query()->sole();
        $this->assertSame(self::QUESTION, $conversation->messages()->where('role', MessageRole::User)->sole()->content);
        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Failed, $answer->status);
        $this->assertSame('', $answer->content);
        $this->assertSame(AskQuestionErrorMessage::for($failure), $answer->error_message);
        $this->assertNotSame('', (string) $answer->error_message);
        $this->assertStringNotContainsStringIgnoringCase('ollama', (string) $answer->error_message);
        $this->assertSame(0, MessageSource::query()->count());
        $request = AiRequest::query()->sole();
        $this->assertSame(AnswerOutcome::Failed, $request->status);
        $this->assertNull($request->first_token_ms);
        $this->assertNull($request->input_tokens);
        $this->assertSame($answer->id, $request->message_id);
        $reservation = CreditReservation::query()->sole();
        $this->assertSame(ReservationStatus::Refunded, $reservation->status);
        $this->assertSame($reservation->id, $answer->credit_reservation_id);
    }

    public function test_a_failure_before_the_search_is_recorded_too(): void
    {
        $failure = new RuntimeException('Base indisponible : secret technique.');
        $this->useSteps(retriever: new LoggingRetriever($this->log, [], $failure));

        $this->assertThrowsFailure($failure);

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Failed, $answer->status);
        $this->assertSame(__('assistant.errors.unexpected'), $answer->error_message);
        $this->assertStringNotContainsString('secret technique', (string) $answer->error_message);
    }

    public function test_an_empty_answer_is_a_failure_and_returns_the_request(): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['  ']));

        $context = app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $this->assertSame(AnswerOutcome::EmptyAnswer, $context->outcome);
        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Failed, $answer->status);
        $this->assertSame(__('assistant.errors.empty_answer'), $answer->error_message);
        $this->assertSame(0, MessageSource::query()->count());
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
    }

    public function test_an_answer_stopped_after_some_text_is_kept_and_the_request_is_kept(): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Le plafond ', 'est de 25 € [1].']));

        foreach (app(AskQuestion::class)->stream($this->user, self::QUESTION) as $event) {
            if ($event instanceof TextDelta) {
                break;
            }
        }

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Stopped, $answer->status);
        $this->assertSame('Le plafond ', $answer->content);
        $this->assertNull($answer->error_message);
        $this->assertSame(3, $answer->sources()->count());
        $this->assertSame(0, $answer->sources()->cited()->count(), 'Le texte reçu ne cite rien.');
        $this->assertSame(AnswerOutcome::StoppedAfterText, AiRequest::query()->sole()->status);
        $reservation = CreditReservation::query()->sole();
        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);
        $this->assertSame($reservation->id, $answer->credit_reservation_id);
    }

    public function test_an_answer_stopped_before_any_text_returns_the_request(): void
    {
        foreach (app(AskQuestion::class)->stream($this->user, self::QUESTION) as $event) {
            if ($event instanceof SourcesFound) {
                break;
            }
        }

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Stopped, $answer->status);
        $this->assertSame('', $answer->content);
        $this->assertSame(0, $answer->sources()->count());
        $this->assertSame(AnswerOutcome::StoppedBeforeText, AiRequest::query()->sole()->status);
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
    }

    public function test_everything_is_recorded_exactly_once_even_if_php_shuts_down_afterwards(): void
    {
        $ask = app(ShutdownCapturingAskQuestion::class);

        $ask->ask($this->user, self::QUESTION);
        ($ask->shutdownCallbacks[0])();

        $this->assertSame(2, Message::query()->count());
        $this->assertSame(1, AiRequest::query()->count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'ai.request')->count());
        $this->assertSame(3, MessageSource::query()->count());
    }

    public function test_php_stopping_in_the_middle_records_a_stopped_answer_once(): void
    {
        $ask = app(ShutdownCapturingAskQuestion::class);

        foreach ($ask->stream($this->user, self::QUESTION) as $event) {
            if ($event instanceof TextDelta) {
                ($ask->shutdownCallbacks[0])();
                ($ask->shutdownCallbacks[0])();
                break;
            }
        }

        $this->assertSame(1, Message::query()->where('role', MessageRole::Assistant)->count());
        $this->assertSame(MessageStatus::Stopped, $this->assistantMessage()->status);
        $this->assertSame(1, AiRequest::query()->count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'ai.request')->count());
    }

    public function test_the_sources_of_an_old_answer_survive_the_deletion_of_the_document_without_any_excerpt_text(): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Plafond [1].']));
        app(AskQuestion::class)->ask($this->user, self::QUESTION);
        $title = $this->chunks[0]->document->title;
        $excerpt = $this->chunks[0]->content;

        $this->chunks[0]->document->delete();

        $source = MessageSource::query()->where('citation_number', 1)->sole();
        $this->assertNull($source->document_chunk_id);
        $this->assertNull($source->document_id);
        $this->assertSame($title, $source->document_title);
        $this->assertSame(SourceAvailability::DocumentDeleted, $source->availability());
        $this->assertSame('Document supprimé', $source->availability()->label());
        $this->assertStringNotContainsString($excerpt, json_encode(DB::table('message_sources')->get()->all(), JSON_UNESCAPED_UNICODE) ?: '');
        $this->assertSame(1, $this->assistantMessage()->sources()->cited()->count());
    }

    public function test_a_document_deleted_while_the_model_was_answering_does_not_lose_the_answer(): void
    {
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Plafond [1].']));
        $this->chunks[0]->document->delete();

        $context = app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $source = MessageSource::query()->where('citation_number', 1)->sole();
        $this->assertNull($source->document_chunk_id);
        $this->assertSame(SourceAvailability::DocumentDeleted, $source->availability());
        $this->assertSame(MessageStatus::Completed, $this->assistantMessage()->status);
    }

    public function test_a_question_can_continue_an_existing_conversation_of_the_same_user(): void
    {
        $first = app(AskQuestion::class)->ask($this->user, 'Première question ?');

        $second = app(AskQuestion::class)->ask($this->user, 'Deuxième question ?', conversationId: $first->conversationId);

        $this->assertSame($first->conversationId, $second->conversationId);
        $conversation = Conversation::query()->sole();
        $this->assertSame('Première question ?', $conversation->title);
        $this->assertSame(4, $conversation->messages()->count());
    }

    public function test_another_users_conversation_cannot_be_continued_and_nothing_is_consumed(): void
    {
        $owner = $this->userWith(free: 5);
        $conversation = Conversation::factory()->for($owner)->create();
        $intruder = $this->userWith(free: 3);

        try {
            app(AskQuestion::class)->ask($intruder, 'Question', conversationId: $conversation->id);
            $this->fail('La conversation d’un autre compte aurait dû donner une 404.');
        } catch (ModelNotFoundException) {
            // 404
        }

        $this->assertSame(0, CreditReservation::query()->where('user_id', $intruder->id)->count());
        $this->assertSame(3, $intruder->fresh()?->free_requests_left);
        $this->assertSame(0, $conversation->messages()->count());
        $this->assertSame([], $this->log->steps);
        $this->assertSame(0, AiRequest::query()->count());
    }

    public function test_an_unknown_conversation_gives_the_same_not_found(): void
    {
        $this->expectException(ModelNotFoundException::class);

        app(AskQuestion::class)->ask($this->user, 'Question', conversationId: 999_999);
    }

    public function test_an_administrator_cannot_continue_someone_elses_conversation_either(): void
    {
        $conversation = Conversation::factory()->for($this->userWith(free: 1))->create();
        $admin = User::factory()->admin()->create();
        $admin->forceFill(['free_requests_left' => 3, 'credits_balance' => 0])->save();

        $this->expectException(ModelNotFoundException::class);

        app(AskQuestion::class)->ask($admin, 'Question', conversationId: $conversation->id);
    }

    public function test_the_conversation_title_comes_from_the_question_and_is_cut_at_a_word(): void
    {
        $question = 'Pouvez-vous me rappeler en détail la procédure complète de remboursement des frais de déplacement professionnels ?';

        app(AskQuestion::class)->ask($this->user, $question);

        $title = (string) Conversation::query()->sole()->title;
        $this->assertLessThanOrEqual(61, mb_strlen($title));
        $this->assertStringEndsWith('…', $title);
        $this->assertStringStartsWith('Pouvez-vous me rappeler', $title);
        $this->assertStringStartsWith(rtrim($title, '…'), $question);
        $this->assertDoesNotMatchRegularExpression('/\s…$/u', $title);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function questionsCutNextToAnAccentedCharacter(): array
    {
        return [
            'mot terminé par « à » avant la coupe' => [str_repeat('a', 50).'à bbbbbbbb cccccccccc', str_repeat('a', 50).'à…'],
            'mot terminé par « é » avant la coupe' => [str_repeat('a', 50).'é bbbbbbbb cccccccccc', str_repeat('a', 50).'é…'],
            'coupe juste après un « à », sans espace' => [str_repeat('a', 59).'à suite de la question', str_repeat('a', 59).'à…'],
            'mot accentué plus long que le titre' => [str_repeat('é', 70), str_repeat('é', 60).'…'],
            'caractère sur quatre octets à la coupe' => [str_repeat('a', 57).'😀😀😀 suite de la question', str_repeat('a', 57).'😀😀😀…'],
        ];
    }

    #[DataProvider('questionsCutNextToAnAccentedCharacter')]
    public function test_a_title_cut_next_to_an_accented_character_stays_valid_utf8_and_the_answer_is_recorded(string $question, string $expectedTitle): void
    {
        // « à » vaut les octets C3 A0 : un rtrim() sur les octets de l'espace insécable (C2 A0) en
        // emportait un et laissait un C3 isolé, que MariaDB refuse (la réponse n'était pas enregistrée).
        app(AskQuestion::class)->ask($this->user, $question);

        $title = (string) Conversation::query()->sole()->title;
        $this->assertTrue(mb_check_encoding($title, 'UTF-8'));
        $this->assertSame($expectedTitle, $title);
        $this->assertSame(1, Message::query()->where('role', MessageRole::Assistant)->count());
    }

    public function test_neither_the_question_nor_the_answer_reach_the_logs(): void
    {
        $logged = $this->captureLogs();
        $secretQuestion = 'Combien gagne Mme Durand-Secret ?';
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, ['Elle gagne 4 242 euros, voir [9].']));
        app(AskQuestion::class)->ask($this->user, $secretQuestion);
        $failure = AiTimeoutException::waitingForResponse('ollama');
        $this->useSteps(generator: new ScriptedAnswerGenerator($this->log, failBefore: $failure));
        try {
            app(AskQuestion::class)->ask($this->user, $secretQuestion.' (bis)');
        } catch (AiTimeoutException) {
            // attendu
        }

        $text = json_encode(array_map(fn (MessageLogged $event): array => [$event->message, $event->context], $logged()), JSON_UNESCAPED_UNICODE) ?: '';
        $activity = json_encode(ActivityLog::query()->get()->toArray(), JSON_UNESCAPED_UNICODE) ?: '';
        foreach (['Durand-Secret', '4 242'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
            $this->assertStringNotContainsString($secret, $activity);
        }
        $this->assertSame(2, ActivityLog::query()->where('action', 'ai.request')->count());
    }

    public function test_a_recording_failure_never_breaks_the_answer_or_the_credit_rule(): void
    {
        Exceptions::fake();
        Message::creating(fn (Message $message) => $message->role === MessageRole::Assistant ? throw new RuntimeException('Écriture impossible.') : null);

        $context = app(AskQuestion::class)->ask($this->user, self::QUESTION);

        $this->assertSame('Réponse utile.', $context->answerText);
        $this->assertSame(AnswerOutcome::Answered, $context->outcome);
        $this->assertNull($context->answerMessageId);
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);
        $this->assertSame(0, Message::query()->where('role', MessageRole::Assistant)->count());
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_a_failure_while_saving_the_question_refunds_the_request(): void
    {
        Message::creating(fn (Message $message) => $message->role === MessageRole::User ? throw new RuntimeException('Écriture impossible.') : null);

        try {
            app(AskQuestion::class)->ask($this->user, self::QUESTION);
            $this->fail('L’erreur aurait dû remonter.');
        } catch (RuntimeException) {
            // attendu
        }

        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);
        $this->assertSame([], $this->log->steps, 'Aucun appel à l’IA sans question enregistrée.');
        $this->assertSame(0, AiRequest::query()->count());
    }

    private function assertThrowsFailure(Throwable $failure): void
    {
        try {
            app(AskQuestion::class)->ask($this->user, self::QUESTION);
            $this->fail('L’erreur aurait dû remonter.');
        } catch (Throwable $exception) {
            $this->assertSame($failure, $exception);
        }
    }

    private function assistantMessage(): Message
    {
        return Message::query()->where('role', MessageRole::Assistant)->sole();
    }

    /**
     * @return Closure(): list<MessageLogged>
     */
    private function captureLogs(): Closure
    {
        $events = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$events): void {
            $events[] = $event;
        });

        return function () use (&$events): array {
            return $events;
        };
    }

    /**
     * @return list<DocumentChunk>
     */
    private function createChunks(User $user, int $count): array
    {
        $chunks = [];

        foreach (range(1, $count) as $number) {
            $document = Document::factory()->for($user)->indexed()->create(['title' => "Note de frais {$number}"]);
            $chunks[] = DocumentChunk::factory()->for($document)->create([
                'position' => 0,
                'content' => "Contenu secret de l’extrait {$number} sur le plafond.",
                'start_offset' => 10 * $number,
                'end_offset' => 10 * $number + 50,
            ]);
        }

        return $chunks;
    }

    /**
     * @return list<ChunkMatch>
     */
    private function sentMatches(): array
    {
        return array_map(fn (DocumentChunk $chunk): ChunkMatch => new ChunkMatch(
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
    }

    private function citedSource(int $number): CitedSource
    {
        $match = $this->sentMatches()[$number - 1];

        return new CitedSource(
            $number,
            $match->documentId,
            $match->documentTitle,
            $match->chunkId,
            $match->startOffset,
            $match->endOffset,
        );
    }

    private function userWith(int $free = 0): User
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => $free, 'credits_balance' => 0])->save();

        return $user;
    }

    private function useSteps(
        ?LoggingRetriever $retriever = null,
        ?ScriptedAnswerGenerator $generator = null,
    ): void {
        $this->app->instance(EmbeddingGenerator::class, new LoggingEmbeddings($this->log, $this->embeddings));
        $this->app->instance(ChunkRetriever::class, $retriever ?? new LoggingRetriever($this->log, $this->sentMatches()));
        $this->app->instance(PromptBuilder::class, new LoggingPromptBuilder($this->log));
        $this->app->instance(AnswerGenerator::class, $generator ?? new ScriptedAnswerGenerator($this->log));
    }
}
