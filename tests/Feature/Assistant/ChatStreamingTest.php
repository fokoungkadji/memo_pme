<?php

namespace Tests\Feature\Assistant;

use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\NoSourcesReason;
use App\Livewire\Assistant\Chat;
use App\Livewire\Assistant\LiveOutput;
use App\Models\AiRequest;
use App\Models\Conversation;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\RagPromptBuilder;
use App\Services\Rag\ChunkMatch;
use App\Support\ChatStopSignal;
use App\Support\ClientConnection;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rag\Answering\Fakes\CallbackAnswerGenerator;
use Tests\Fixtures\RecordingLiveOutput;
use Tests\TestCase;

/**
 * La réponse en direct du chat (tâche 21.2) : ce que la page envoie au navigateur pendant la réponse
 * (`wire:stream`, capté par `RecordingLiveOutput`), l'arrêt et « Réessayer ».
 */
class ChatStreamingTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    private const string TOKEN = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    private RecordingLiveOutput $output;

    protected function setUp(): void
    {
        parent::setUp();

        $output = $this->app->make(LiveOutput::class);
        $this->assertInstanceOf(RecordingLiveOutput::class, $output);
        $this->output = $output;
    }

    public function test_the_answer_is_shown_step_by_step_and_word_by_word(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator(['Le plafond ', 'est de ', '25 euros.']));

        Livewire::test(Chat::class)->set('question', 'Quel est le plafond ?')->call('send', self::TOKEN)->assertHasNoErrors();

        $this->assertSame([1, 2, 3], $this->output->steps(), 'Recherche, lecture des extraits, rédaction, dans cet ordre.');
        $this->assertSame('Le plafond est de 25 euros.', $this->output->appended('answer'));
        $this->assertSame('announce', $this->output->sent[0]['target']);
        $this->assertSame('Réponse en cours.', $this->output->sent[0]['html']);
        // La réponse terminée est annoncée en dernier (une fois, pas mot à mot) : le fil n'est plus une région aria-live.
        $this->assertSame('Le plafond est de 25 euros.', $this->output->lastReplacement('announce'));
    }

    public function test_each_step_is_announced_once_for_screen_readers_without_reading_the_text_word_by_word(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator(['Un ', 'deux ', 'trois.'], whileWaiting: function (Closure $onWaiting): void {
            $onWaiting(3);
            $onWaiting(2);
            $onWaiting(1);
        }));

        Livewire::test(Chat::class)->set('question', 'Quel est le plafond ?')->call('send', self::TOKEN);

        $announcements = array_column(array_filter($this->output->sent, fn (array $item): bool => $item['target'] === 'announce'), 'html');

        $this->assertSame(['Réponse en cours.', 'Lecture des extraits', 'Rédaction de la réponse', 'Un deux trois.'], $announcements);
        $this->assertSame([], array_filter($this->output->sent, fn (array $item): bool => $item['mode'] === 'append' && $item['target'] === 'announce'));
    }

    public function test_the_number_of_cited_sources_is_announced_after_the_answer_and_never_the_excerpts(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator(['Le plafond est de ', '25 euros [1].']));

        Livewire::test(Chat::class)->set('question', 'Quel est le plafond ?')->call('send', self::TOKEN);

        $this->assertSame('Le plafond est de 25 euros [1]. 1 source citée.', $this->output->lastReplacement('announce'));

        foreach ($this->output->sent as $item) {
            $this->assertStringNotContainsString('Le plafond des repas est de 25 euros.', (string) $item['html'], 'Le texte de l’extrait n’est jamais envoyé aux lecteurs d’écran.');
        }
    }

    public function test_the_announced_citations_use_the_numbers_shown_in_the_thread(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator(['Le plafond est de 25 euros [2].']));
        $existing = DocumentChunk::query()->firstOrFail();
        $document = $existing->document()->firstOrFail();
        $first = new ChunkMatch($existing->id, $document->id, $document->title, 0, $existing->content, 0, 37, null, 0.2);
        $chunk = DocumentChunk::factory()->for($document)->create(['position' => 1, 'content' => 'Second passage.', 'end_offset' => 15]);
        $second = new ChunkMatch($chunk->id, $document->id, $document->title, 1, $chunk->content, 0, 15, null, 0.3);
        $this->app->instance(ChunkRetriever::class, new class([$first, $second]) implements ChunkRetriever
        {
            /** @param list<ChunkMatch> $matches */
            public function __construct(private readonly array $matches) {}

            public function retrieve(AnswerContext $context): array
            {
                return $this->matches;
            }
        });

        Livewire::test(Chat::class)->set('question', 'Quel est le plafond ?')->call('send', self::TOKEN);

        $announced = (string) $this->output->lastReplacement('announce');
        $this->assertSame('Le plafond est de 25 euros [1]. 1 source citée.', $announced);
    }

    public function test_a_failed_answer_is_announced_with_the_message_shown_in_the_thread(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator(['Jamais lu'], whileWaiting: function (): void {
            throw AiTimeoutException::waitingForResponse('ollama');
        }));

        Livewire::test(Chat::class)->set('question', 'Ma question')->call('send', self::TOKEN);

        $failed = $this->assistantMessage();
        $this->assertSame(MessageStatus::Failed, $failed->status);
        $this->assertSame($failed->error_message.' '.__('assistant.chat.not_counted'), $this->output->lastReplacement('announce'));
    }

    public function test_the_text_from_the_model_is_escaped_before_it_is_sent_to_the_browser(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator(['<img src=x onerror=alert(1)> ', 'a & b "c"']));

        Livewire::test(Chat::class)->set('question', 'Question')->call('send', self::TOKEN);

        $sent = $this->output->appended('answer');

        $this->assertStringNotContainsString('<img', $sent);
        $this->assertSame(e('<img src=x onerror=alert(1)> a & b "c"'), $sent);
    }

    public function test_the_position_in_the_queue_is_shown_while_another_answer_is_running(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator(['Réponse.'], whileWaiting: function (Closure $onWaiting): void {
            $onWaiting(3);
            $onWaiting(2);
            $onWaiting(1);
        }));

        Livewire::test(Chat::class)->set('question', 'Question')->call('send', self::TOKEN);

        $progress = array_column(array_filter($this->output->sent, fn (array $item): bool => $item['target'] === 'progress'), 'html');
        $withQueue = array_values(array_filter($progress, fn (string $html): bool => str_contains($html, 'avant la vôtre')));

        $this->assertCount(2, $withQueue);
        $this->assertStringContainsString('2 questions avant la vôtre', $withQueue[0]);
        $this->assertStringContainsString('1 question avant la vôtre', $withQueue[1]);
        $this->assertStringNotContainsString('avant la vôtre', end($progress), 'Plus de file une fois la rédaction commencée.');
    }

    public function test_a_trailing_not_found_sentence_is_removed_from_the_displayed_text(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator(['Le plafond est de 25 euros [1]. ', RagPromptBuilder::NOT_FOUND_ANSWER]));

        Livewire::test(Chat::class)->set('question', 'Question')->call('send', self::TOKEN);

        $corrected = $this->output->lastReplacement('answer');

        $this->assertNotNull($corrected);
        $this->assertStringContainsString('25 euros', $corrected);
        $this->assertStringNotContainsString('Je ne trouve pas', $corrected);
    }

    public function test_a_not_found_answer_replaces_the_text_and_is_never_shown_word_by_word(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->useGenerator(new CallbackAnswerGenerator(['Je ne trouve pas ', 'cette information ', 'dans vos documents.']));

        Livewire::test(Chat::class)->set('question', 'Question')->call('send', self::TOKEN);

        $this->assertSame('', $this->output->appended('answer'), 'La phrase retenue n’est jamais diffusée mot à mot.');
        $this->assertSame(e(RagPromptBuilder::NOT_FOUND_ANSWER), $this->output->lastReplacement('answer'));
        $this->assertSame(MessageStatus::NotFound, $this->assistantMessage()->status);
        $this->assertSame(5, $user->fresh()->free_requests_left, 'Une réponse introuvable rend la requête.');
    }

    public function test_a_question_without_any_source_shows_the_planned_message_and_never_calls_the_model(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $generator = new CallbackAnswerGenerator;
        $this->useGenerator($generator);
        $this->app->instance(ChunkRetriever::class, new class implements ChunkRetriever
        {
            public function retrieve(AnswerContext $context): array
            {
                return [];
            }
        });

        Livewire::test(Chat::class)->set('question', 'Question')->call('send', self::TOKEN);

        $this->assertSame(0, $generator->calls);
        $this->assertSame(e(NoSourcesReason::NothingFound->message()), $this->output->lastReplacement('answer'));
        $this->assertSame([1], $this->output->steps());
        $this->assertSame(5, $user->fresh()->free_requests_left);
    }

    public function test_a_stop_before_the_first_word_keeps_the_question_and_refunds_the_request(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->useGenerator(new CallbackAnswerGenerator(['Début ', 'fin.']));
        (new ChatStopSignal)->request($user, self::TOKEN);

        Livewire::test(Chat::class)->set('question', 'Ma question')->call('send', self::TOKEN)->assertSet('question', 'Ma question');

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Stopped, $answer->status);
        $this->assertSame('', $this->output->appended('answer'));
        $this->assertSame(5, $user->fresh()->free_requests_left);
        $this->assertFalse((new ChatStopSignal)->isRequested($user, self::TOKEN), 'Le drapeau est effacé en fin de réponse.');
    }

    public function test_a_stop_requested_before_the_first_chunk_arrives_shows_nothing_and_refunds_the_request(): void
    {
        $this->travelTo('2026-12-28 10:00:00.000');
        $user = $this->chatUser();
        $this->actingAs($user);
        // L'arrêt est demandé pendant « Lecture des extraits » (le modèle lit encore le prompt) ; le premier morceau arrive 500 ms plus tard.
        $this->useGenerator(new CallbackAnswerGenerator(['G', 'arantir ', 'la sécurité.'], whileWaiting: function () use ($user): void {
            (new ChatStopSignal)->request($user, self::TOKEN);
            $this->assertSame(ChatStopSignal::nowMilliseconds(), (new ChatStopSignal)->requestedAtMilliseconds($user, self::TOKEN));
            $this->travel(500)->milliseconds();
        }));

        Livewire::test(Chat::class)->set('question', 'Ma question')->call('send', self::TOKEN)->assertSet('question', 'Ma question');

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Stopped, $answer->status);
        $this->assertSame('', $answer->content, 'Le premier morceau, jamais montré, n’est pas enregistré comme texte partiel.');
        $this->assertSame('', $this->output->appended('answer'));
        $this->assertSame(5, $user->fresh()->free_requests_left, 'Aucun mot montré : la requête est rendue.');
        $this->assertNull(AiRequest::query()->latest('id')->value('first_token_ms'), 'Pas de « premier mot » pour un texte jamais montré.');
    }

    public function test_a_stop_requested_after_the_first_chunk_arrived_keeps_the_text_already_shown(): void
    {
        $this->travelTo('2026-12-28 10:00:00.000');
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->useGenerator(new CallbackAnswerGenerator(['Début ', 'milieu ', 'fin.'], function (int $index) use ($user): void {
            if ($index === 0) {
                $this->travel(500)->milliseconds();
                (new ChatStopSignal)->request($user, self::TOKEN);
            }
        }));

        Livewire::test(Chat::class)->set('question', 'Ma question')->call('send', self::TOKEN);

        $answer = $this->assistantMessage();
        $this->assertSame('Début milieu ', $answer->content);
        $this->assertSame(4, $user->fresh()->free_requests_left);
    }

    public function test_a_stop_while_the_start_of_the_answer_is_held_never_shows_the_not_found_sentence(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        // Le début est retenu tant qu’il peut devenir « je ne trouve pas » : rien n’est diffusé, l’arrêt doit quand même être vu.
        $this->useGenerator(new CallbackAnswerGenerator(
            ['Je ne trouve pas ', 'cette information ', 'dans vos documents.'],
            function (int $index) use ($user): void {
                if ($index === 0) {
                    (new ChatStopSignal)->request($user, self::TOKEN);
                }
            },
        ));

        Livewire::test(Chat::class)->set('question', 'Ma question')->call('send', self::TOKEN)->assertSet('question', 'Ma question');

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Stopped, $answer->status);
        $this->assertSame('', $answer->content);
        $this->assertSame('', $this->output->appended('answer'));
        $this->assertNotContains(e(NoSourcesReason::NothingFound->message()), array_column($this->output->sent, 'html'));
        $this->assertSame(5, $user->fresh()->free_requests_left);
    }

    public function test_a_stop_during_the_text_keeps_the_partial_answer_and_the_request(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->useGenerator(new CallbackAnswerGenerator(['Début ', 'milieu ', 'fin.'], function (int $index) use ($user): void {
            if ($index === 0) {
                (new ChatStopSignal)->request($user, self::TOKEN);
            }
        }));

        Livewire::test(Chat::class)->set('question', 'Ma question')->call('send', self::TOKEN)->assertSet('question', '');

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Stopped, $answer->status);
        $this->assertSame('Début milieu ', $answer->content);
        $this->assertSame('Début milieu ', $this->output->appended('answer'));
        $this->assertSame(4, $user->fresh()->free_requests_left, 'Du texte a été montré : la requête est gardée.');
        $this->assertSame('Début milieu Réponse arrêtée.', $this->output->lastReplacement('announce'), 'Un arrêt est annoncé : le fil n’est plus une région aria-live.');
    }

    public function test_a_stop_while_waiting_in_the_queue_refunds_the_request(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->useGenerator(new CallbackAnswerGenerator(['Réponse.'], whileWaiting: function (Closure $onWaiting) use ($user): void {
            (new ChatStopSignal)->request($user, self::TOKEN);
            $onWaiting(2);
        }));

        Livewire::test(Chat::class)->set('question', 'Ma question')->call('send', self::TOKEN);

        $this->assertSame(MessageStatus::Stopped, $this->assistantMessage()->status);
        $this->assertSame('', $this->output->appended('answer'));
        $this->assertSame(5, $user->fresh()->free_requests_left);
    }

    public function test_the_stop_flag_of_another_account_does_not_stop_this_answer(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->useGenerator(new CallbackAnswerGenerator(['Réponse ', 'complète.']));
        (new ChatStopSignal)->request(User::factory()->create(), self::TOKEN);

        Livewire::test(Chat::class)->set('question', 'Question')->call('send', self::TOKEN);

        $this->assertSame(MessageStatus::Completed, $this->assistantMessage()->status);
        $this->assertSame('Réponse complète.', $this->output->appended('answer'));
    }

    public function test_a_closed_tab_stops_the_answer_like_the_stop_button(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $connection = new class extends ClientConnection
        {
            public bool $aborted = false;

            public ?int $timeLimit = null;

            public function prepareLongResponse(int $timeLimitSeconds): void
            {
                $this->timeLimit = $timeLimitSeconds;
            }

            public function isAborted(): bool
            {
                return $this->aborted;
            }
        };
        $this->app->instance(ClientConnection::class, $connection);
        $this->useGenerator(new CallbackAnswerGenerator(['Début ', 'milieu ', 'fin.'], function (int $index) use ($connection): void {
            if ($index === 0) {
                $connection->aborted = true;
            }
        }));

        Livewire::test(Chat::class)->set('question', 'Question')->call('send', self::TOKEN);

        $this->assertSame(MessageStatus::Stopped, $this->assistantMessage()->status);
        $this->assertSame('Début milieu ', $this->assistantMessage()->content);
        $this->assertGreaterThan(30, $connection->timeLimit, 'La requête dépasse les 30 s par défaut de PHP-FPM.');
    }

    public function test_an_error_during_the_answer_keeps_the_partial_text_and_offers_to_retry(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $failure = AiStreamInterruptedException::after('Début ', AiTimeoutException::waitingForResponse('ollama'));
        $generator = new CallbackAnswerGenerator(['Début ', 'suite.'], function (int $index, int $call) use ($failure): void {
            if ($call === 1 && $index === 0) {
                throw $failure;
            }
        });
        $this->useGenerator($generator);

        $test = Livewire::test(Chat::class)->set('question', 'Ma question')->call('send', self::TOKEN);

        $failed = $this->assistantMessage();
        $this->assertSame(MessageStatus::Interrupted, $failed->status);
        $this->assertSame('Début ', $failed->content);
        $this->assertSame(5, $user->fresh()->free_requests_left, 'Une réponse interrompue par une erreur rend la requête.');
        $this->assertSame('Début '.__('assistant.chat.interrupted').' '.__('assistant.chat.not_counted'), $this->output->lastReplacement('announce'));
        $this->assertStringContainsString('data-message-id="'.$failed->id.'"', $test->html(), 'Le bouton « Réessayer » est proposé.');

        $test->assertSet('question', 'Ma question');
        $test->call('retry', $failed->id, self::TOKEN);
        $test->assertSet('question', '');

        $questions = Message::query()->where('role', MessageRole::User)->pluck('content')->all();
        $this->assertSame(['Ma question', 'Ma question'], $questions, 'La même question est reposée.');
        $this->assertSame(MessageStatus::Completed, $this->assistantMessage()->status);
        $this->assertStringNotContainsString('data-message-id', $test->html(), 'Plus de « Réessayer » une fois la réponse obtenue.');
        $this->assertSame(4, $user->fresh()->free_requests_left);
    }

    public function test_retry_only_works_on_a_failed_answer_of_the_current_conversation(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $mine = Conversation::factory()->for($user)->create();
        $completed = Message::factory()->for($mine)->assistant()->create(['status' => MessageStatus::Completed]);

        Livewire::test(Chat::class, ['conversation' => $mine->id])
            ->call('retry', $completed->id, self::TOKEN)
            ->assertNotFound();
    }

    public function test_retry_refuses_an_old_failed_answer_when_newer_messages_exist(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $mine = Conversation::factory()->for($user)->create();
        Message::factory()->for($mine)->create();
        $old = Message::factory()->for($mine)->assistant()->create(['status' => MessageStatus::Failed]);
        Message::factory()->for($mine)->create();
        Message::factory()->for($mine)->assistant()->create(['status' => MessageStatus::Completed]);

        Livewire::test(Chat::class, ['conversation' => $mine->id])
            ->call('retry', $old->id, self::TOKEN)
            ->assertNotFound();

        $this->assertSame(2, Message::query()->where('role', MessageRole::User)->count(), 'Aucune question n\'est reposée.');
    }

    public function test_retry_refuses_the_failed_answer_of_another_account(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $mine = Conversation::factory()->for($user)->create();
        $theirs = Conversation::factory()->for(User::factory()->create())->create();
        Message::factory()->for($theirs)->create();
        $failed = Message::factory()->for($theirs)->assistant()->create(['status' => MessageStatus::Failed]);

        Livewire::test(Chat::class, ['conversation' => $mine->id])
            ->call('retry', $failed->id, self::TOKEN)
            ->assertNotFound();
    }

    public function test_the_first_question_still_opens_the_conversation_when_the_answer_is_streamed(): void
    {
        $this->actingAs($this->chatUser());
        $this->useGenerator(new CallbackAnswerGenerator);

        Livewire::test(Chat::class)->set('question', 'Question')->call('send', self::TOKEN)->assertDispatched('conversation-opened');
    }

    private function useGenerator(CallbackAnswerGenerator $generator): void
    {
        $this->app->instance(AnswerGenerator::class, $generator);
    }

    private function assistantMessage(): Message
    {
        return Message::query()->where('role', MessageRole::Assistant)->latest('id')->firstOrFail();
    }
}
