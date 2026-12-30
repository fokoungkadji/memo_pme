<?php

namespace Tests\Feature\Assistant;

use App\Ai\Exceptions\AiStreamInterruptedException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Enums\AnswerOutcome;
use App\Livewire\Assistant\Chat;
use App\Models\Message;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\RagPromptBuilder;
use App\Support\ChatStopSignal;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Rag\Answering\Fakes\CallbackAnswerGenerator;
use Tests\TestCase;

/**
 * « Aucune requête décomptée » n’est affiché que lorsque c’est vrai (AnswerOutcome::keepsRequest()) : le texte
 * du fil est comparé au solde réel du compte, issue par issue (tâche 14.3).
 */
class ChatRefundNoticeTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    private const string TOKEN = 'a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

    /**
     * @return array<string, array{0: AnswerOutcome, 1: bool}>
     */
    public static function outcomes(): array
    {
        return [
            'réponse complète' => [AnswerOutcome::Answered, false],
            'réponse vide' => [AnswerOutcome::EmptyAnswer, true],
            'échec avant le premier mot' => [AnswerOutcome::Failed, true],
            'interrompue après du texte' => [AnswerOutcome::Interrupted, true],
            'arrêt avant le premier mot' => [AnswerOutcome::StoppedBeforeText, true],
            'arrêt après du texte' => [AnswerOutcome::StoppedAfterText, false],
            'introuvable selon le modèle' => [AnswerOutcome::NotFound, true],
        ];
    }

    #[DataProvider('outcomes')]
    public function test_the_thread_says_the_request_was_not_counted_only_when_it_is_true(AnswerOutcome $outcome, bool $refunded): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $stop = function () use ($user): void {
            (new ChatStopSignal)->request($user, self::TOKEN);
        };
        $this->app->instance(AnswerGenerator::class, match ($outcome) {
            AnswerOutcome::Answered => new CallbackAnswerGenerator(['Vingt-cinq euros.']),
            AnswerOutcome::EmptyAnswer => new CallbackAnswerGenerator(['']),
            AnswerOutcome::Failed => new CallbackAnswerGenerator(['Jamais lu'], whileWaiting: function (): void {
                throw AiTimeoutException::waitingForResponse('ollama');
            }),
            AnswerOutcome::Interrupted => new CallbackAnswerGenerator(['Début ', 'suite.'], function (): void {
                throw AiStreamInterruptedException::after('Début ', AiTimeoutException::waitingForResponse('ollama'));
            }),
            AnswerOutcome::StoppedBeforeText => new CallbackAnswerGenerator(['Début.'], whileWaiting: function (Closure $onWaiting) use ($stop): void {
                $stop();
                $onWaiting(1);
            }),
            AnswerOutcome::StoppedAfterText => new CallbackAnswerGenerator(['Début ', 'milieu ', 'fin.'], function (int $index) use ($stop): void {
                if ($index === 0) {
                    $this->travel(500)->milliseconds();
                    $stop();
                }
            }),
            default => new CallbackAnswerGenerator([RagPromptBuilder::NOT_FOUND_ANSWER]),
        });

        Livewire::test(Chat::class)->set('question', 'Quel est le plafond ?')->call('send', self::TOKEN);

        $this->assertSame($outcome->keepsRequest(), ! $refunded);
        $this->assertSame($refunded ? 5 : 4, $user->fresh()->free_requests_left);

        $thread = Livewire::test(Chat::class, ['conversation' => Message::query()->latest('id')->value('conversation_id')]);
        $refunded
            ? $thread->assertSee(__('assistant.chat.not_counted'))
            : $thread->assertDontSee(__('assistant.chat.not_counted'));
        $outcome === AnswerOutcome::NotFound
            ? $thread->assertSee(__('assistant.chat.not_found_hint'))
            : $thread->assertDontSee(__('assistant.chat.not_found_hint'));
    }

    public function test_the_waiting_indicator_says_the_answer_can_take_almost_a_minute_until_the_writing_starts(): void
    {
        $hint = __('assistant.chat.live.slow_hint');

        $this->assertStringContainsString($hint, $this->blade('<x-chat-progress :step="1" />')->__toString());
        $this->assertStringContainsString($hint, $this->blade('<x-chat-progress :step="2" />')->__toString());
        $this->assertStringNotContainsString($hint, $this->blade('<x-chat-progress :step="3" />')->__toString());
    }
}
