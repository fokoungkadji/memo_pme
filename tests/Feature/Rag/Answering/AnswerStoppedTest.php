<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Testing\FakeTextGenerator;
use App\Enums\AnswerOutcome;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\AnswerStopped;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Models\CreditReservation;
use App\Models\Message;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Events\SourcesCited;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\Answering\StreamingAnswerGenerator;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Assistant\PreparesChat;
use Tests\Feature\Rag\Answering\Fakes\CallbackAnswerGenerator;
use Tests\TestCase;

/**
 * Un arrêt demandé par l'utilisateur (tâche 21.2) est une issue normale de `AskQuestion`, jamais une erreur :
 * la requête est rendue si aucun mot n'a été diffusé, gardée sinon, et le texte partiel est enregistré.
 */
class AnswerStoppedTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->chatUser(free: 3);
    }

    public function test_a_stop_during_the_queue_wait_refunds_the_request_and_records_a_stopped_answer(): void
    {
        $this->app->instance(AnswerGenerator::class, new CallbackAnswerGenerator(whileWaiting: fn (Closure $onWaiting) => $onWaiting(2)));

        $context = $this->runToTheEnd(function (int $position): void {
            throw new AnswerStopped;
        });

        $this->assertSame(AnswerOutcome::StoppedBeforeText, $context->outcome);
        $this->assertSame(3, $this->user->fresh()->free_requests_left, 'Rien n’a été diffusé : la requête est rendue.');
        $this->assertSame(ReservationStatus::Refunded, CreditReservation::query()->sole()->status);

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Stopped, $answer->status);
        $this->assertSame('', $answer->content);
    }

    public function test_a_stop_before_the_first_word_refunds_the_request(): void
    {
        $this->app->instance(AnswerGenerator::class, new CallbackAnswerGenerator);

        $stream = app(AskQuestion::class)->stream($this->user, 'Quel est le plafond ?');
        $stream->current();
        $stream->throw(new AnswerStopped);

        $this->assertSame(AnswerOutcome::StoppedBeforeText, $stream->getReturn()->outcome);
        $this->assertSame(3, $this->user->fresh()->free_requests_left);
        $this->assertSame(MessageStatus::Stopped, $this->assistantMessage()->status);
    }

    public function test_a_stop_after_some_text_keeps_the_request_and_the_partial_answer(): void
    {
        $this->app->instance(AnswerGenerator::class, new CallbackAnswerGenerator(['Début ', 'milieu ', 'fin.']));

        $stream = app(AskQuestion::class)->stream($this->user, 'Quel est le plafond ?');

        foreach ($stream as $event) {
            if ($event instanceof TextDelta && $event->text === 'milieu ') {
                $stream->throw(new AnswerStopped);

                break;
            }
        }

        $context = $stream->getReturn();
        $this->assertSame(AnswerOutcome::StoppedAfterText, $context->outcome);
        $this->assertSame(2, $this->user->fresh()->free_requests_left, 'Des mots ont été diffusés : la requête est gardée.');
        $this->assertSame(ReservationStatus::Confirmed, CreditReservation::query()->sole()->status);

        $answer = $this->assistantMessage();
        $this->assertSame(MessageStatus::Stopped, $answer->status);
        $this->assertSame('Début milieu ', $answer->content);
        $this->assertSame($answer->id, $context->answerMessageId);
    }

    public function test_a_stop_received_after_the_answer_was_settled_keeps_the_recorded_outcome(): void
    {
        $this->app->instance(AnswerGenerator::class, new CallbackAnswerGenerator(['Le plafond est de 25 euros [1].']));

        $stream = app(AskQuestion::class)->stream($this->user, 'Quel est le plafond ?');

        foreach ($stream as $event) {
            if ($event instanceof SourcesCited) {
                $stream->throw(new AnswerStopped);

                break;
            }
        }

        $this->assertSame(AnswerOutcome::Answered, $stream->getReturn()->outcome);
        $this->assertSame(MessageStatus::Completed, $this->assistantMessage()->status);
        $this->assertSame(2, $this->user->fresh()->free_requests_left);
    }

    public function test_the_queue_place_is_released_after_a_stop(): void
    {
        $this->app->instance(TextGenerator::class, new FakeTextGenerator);
        $this->app->bind(AnswerGenerator::class, StreamingAnswerGenerator::class);

        $stream = app(AskQuestion::class)->stream($this->user, 'Quel est le plafond ?');

        foreach ($stream as $event) {
            if ($event instanceof TextDelta) {
                $this->assertSame(1, DB::table('ai_queue_tickets')->count(), 'La place est prise pendant la réponse.');
                $stream->throw(new AnswerStopped);

                break;
            }
        }

        $this->assertSame(0, DB::table('ai_queue_tickets')->count(), 'La place de la file est rendue dès l’arrêt.');
    }

    public function test_a_second_question_is_refused_while_the_first_one_is_streaming(): void
    {
        $refused = false;
        $user = $this->user;
        $this->app->instance(AnswerGenerator::class, new CallbackAnswerGenerator(['Un ', 'deux ', 'trois.'], function (int $index) use (&$refused, $user): void {
            if ($index !== 0) {
                return;
            }

            try {
                app(AskQuestion::class)->stream($user, 'Une autre question');
            } catch (QuestionAlreadyInProgressException) {
                $refused = true;
            }
        }));

        app(AskQuestion::class)->ask($this->user, 'Première question');

        $this->assertTrue($refused, 'Une seconde question pendant la réponse est refusée (double envoi impossible).');
        $this->assertSame(2, $this->user->fresh()->free_requests_left, 'Seule la première question a consommé une requête.');
    }

    private function runToTheEnd(Closure $onWaiting): AnswerContext
    {
        $stream = app(AskQuestion::class)->stream($this->user, 'Quel est le plafond ?', $onWaiting);

        foreach ($stream as $event) {
            // Le flux est lu jusqu'au bout.
        }

        return $stream->getReturn();
    }

    private function assistantMessage(): Message
    {
        return Message::query()->where('role', MessageRole::Assistant)->sole();
    }
}
