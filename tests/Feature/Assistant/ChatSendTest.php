<?php

namespace Tests\Feature\Assistant;

use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Testing\FakeTextGenerator;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Livewire\Assistant\Chat;
use App\Models\Conversation;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Services\CreditReservations;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Rag\Answering\Fakes\ScriptedAnswerGenerator;
use Tests\Feature\Rag\Answering\Fakes\StepLog;
use Tests\TestCase;

class ChatSendTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    public function test_a_question_is_answered_saved_and_the_input_emptied(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);

        $test = Livewire::test(Chat::class)
            ->set('question', 'Quel est le plafond des repas ?')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('question', '');

        $conversation = Conversation::query()->where('user_id', $user->id)->sole();
        $messages = $conversation->messages()->orderBy('id')->get();

        $this->assertSame([MessageRole::User, MessageRole::Assistant], $messages->pluck('role')->all());
        $this->assertSame('Quel est le plafond des repas ?', $messages[0]->content);
        $this->assertSame(FakeTextGenerator::DEFAULT_RESPONSE, $messages[1]->content);
        $this->assertSame(MessageStatus::Completed, $messages[1]->status);
        $test->assertSet('conversationId', $conversation->id)
            ->assertDispatched('conversation-opened', url: route('assistant.conversation', $conversation));
        $this->assertSame(4, $user->fresh()->free_requests_left);
    }

    public function test_the_conversation_url_is_announced_only_for_the_first_question(): void
    {
        $this->actingAs($this->chatUser());

        $test = Livewire::test(Chat::class)->set('question', 'Première question')->call('send');
        $test->set('question', 'Seconde question')->call('send')->assertNotDispatched('conversation-opened');

        $this->assertSame(1, Conversation::query()->count());
        $this->assertSame(4, Conversation::query()->first()->messages()->count());
    }

    public function test_a_question_continues_the_open_conversation(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->actingAs($user);

        Livewire::test(Chat::class, ['conversation' => $conversation->id])
            ->set('question', 'Une suite')
            ->call('send')
            ->assertHasNoErrors();

        $this->assertSame(1, Conversation::query()->count());
        $this->assertSame(2, $conversation->messages()->count());
    }

    public function test_an_empty_question_is_refused_and_nothing_is_consumed(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);

        $test = Livewire::test(Chat::class)->set('question', "  \n  ")->call('send');

        $this->assertSame(['Écrivez votre question.'], $test->errors()->get('question'));
        $this->assertSame(0, Conversation::query()->count());
        $this->assertSame(5, $user->fresh()->free_requests_left);
    }

    public function test_a_question_longer_than_the_limit_is_refused_and_kept_in_the_input(): void
    {
        $this->actingAs($this->chatUser());
        $max = (int) config('ai.questions.max_characters');
        $text = str_repeat('a', $max + 1);

        $test = Livewire::test(Chat::class)->set('question', $text)->call('send');

        $this->assertStringContainsString('trop longue', $test->errors()->first('question'));
        $test->assertSet('question', $text);
        $this->assertSame(0, Conversation::query()->count());
    }

    public function test_the_rate_limit_message_is_shown_beside_the_input_and_the_text_is_kept(): void
    {
        $this->actingAs($this->chatUser());
        config(['ai.questions.per_minute' => 1]);

        $test = Livewire::test(Chat::class)->set('question', 'Première')->call('send')->assertHasNoErrors();
        $test->set('question', 'Seconde')->call('send');

        $this->assertStringContainsString('Réessayez dans', $test->errors()->first('question'));
        $test->assertSet('question', 'Seconde');
    }

    public function test_without_any_request_left_the_message_links_to_the_credits_page_and_the_text_is_kept(): void
    {
        $user = $this->chatUser(free: 0);
        $this->actingAs($user);

        $test = Livewire::test(Chat::class)->set('question', 'Ma question')->call('send');

        $this->assertSame([__('credits.insufficient')], $test->errors()->get('question'));
        $test->assertSet('question', 'Ma question')
            ->assertSet('needsCredits', true)
            ->assertSee(route('credits.index'), false);
        $this->assertSame(0, Conversation::query()->count());
    }

    public function test_a_question_already_in_progress_is_refused_and_the_text_is_kept(): void
    {
        $user = $this->chatUser();
        app(CreditReservations::class)->reserve($user);
        $this->actingAs($user);

        $test = Livewire::test(Chat::class)->set('question', 'Une autre question')->call('send');

        $this->assertStringContainsString('Une question est déjà en cours', $test->errors()->first('question'));
        $test->assertSet('question', 'Une autre question');
        $this->assertSame(1, CreditReservation::query()->count());
    }

    public function test_a_double_submission_cannot_start_two_answers(): void
    {
        $user = $this->chatUser();
        app(CreditReservations::class)->reserve($user);
        $this->actingAs($user);

        $test = Livewire::test(Chat::class)->set('question', 'Question')->call('send')->call('send');

        $this->assertSame(0, Conversation::query()->count());
        $this->assertSame(1, CreditReservation::query()->count());
        $this->assertNotNull($test->errors()->first('question'));
    }

    public function test_a_failing_model_keeps_the_text_and_shows_the_failed_answer_in_the_history(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->app->instance(AnswerGenerator::class, new ScriptedAnswerGenerator(
            new StepLog,
            failBefore: AiProviderUnavailableException::connectionRefused('ollama'),
        ));

        $test = Livewire::test(Chat::class)->set('question', 'Ma question')->call('send');

        $conversation = Conversation::query()->where('user_id', $user->id)->sole();
        $failed = $conversation->messages()->where('role', MessageRole::Assistant)->sole();

        $this->assertSame(MessageStatus::Failed, $failed->status);
        $this->assertNotNull($failed->error_message);
        $test->assertSet('question', 'Ma question')
            ->assertSet('conversationId', $conversation->id)
            ->assertSee($failed->error_message);
        $this->assertSame(5, $user->fresh()->free_requests_left, 'La requête est rendue quand le modèle échoue.');
    }

    public function test_an_unexpected_error_gives_a_generic_message_without_technical_detail(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $this->app->instance(AnswerGenerator::class, new ScriptedAnswerGenerator(
            new StepLog,
            failBefore: new \RuntimeException('SQLSTATE secret'),
        ));

        $test = Livewire::test(Chat::class)->set('question', 'Ma question')->call('send');

        $test->assertDontSee('SQLSTATE')->assertDontSee('secret')->assertSet('question', 'Ma question');
        $this->assertSame(
            __('assistant.errors.unexpected'),
            Conversation::query()->sole()->messages()->where('role', MessageRole::Assistant)->sole()->error_message,
        );
    }

    public function test_without_a_ready_document_nothing_is_recorded_and_the_reason_is_given(): void
    {
        $user = $this->chatUser(withReadyDocument: false);
        $this->actingAs($user);

        $test = Livewire::test(Chat::class)->set('question', 'Bonjour')->call('send');

        $this->assertSame([__('assistant.not_found.no_documents')], $test->errors()->get('question'));
        $test->assertSet('question', 'Bonjour');
        $this->assertSame(0, Conversation::query()->count());
        $this->assertSame(5, $user->fresh()->free_requests_left);
    }

    public function test_a_document_that_disappears_between_page_load_and_send_is_handled(): void
    {
        $user = $this->chatUser();
        $this->actingAs($user);
        $test = Livewire::test(Chat::class);
        Document::query()->where('user_id', $user->id)->delete();

        $test->set('question', 'Bonjour')->call('send');

        $this->assertSame([__('assistant.not_found.no_documents')], $test->errors()->get('question'));
    }

    public function test_a_conversation_removed_from_the_account_gives_a_404_on_send(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->actingAs($user);
        $snapshot = Livewire::test(Chat::class, ['conversation' => $conversation->id])->snapshot;
        $conversation->delete();

        // Une vraie requête de mise à jour : Livewire::test() relance l'exception sans le gestionnaire d'erreurs.
        $this->postJson(Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => ['question' => 'Bonjour'],
            'calls' => [['path' => '', 'method' => 'send', 'params' => []]],
        ]]], ['X-Livewire' => 'true'])->assertNotFound();

        $this->assertSame(0, Conversation::query()->count());
    }

    public function test_the_user_id_of_the_conversation_is_never_read_from_the_browser(): void
    {
        $user = $this->chatUser();
        $victim = $this->chatUser();
        $this->actingAs($user);

        Livewire::test(Chat::class)->set('question', 'Ma question')->call('send');

        $this->assertSame(0, Conversation::query()->where('user_id', $victim->id)->count());
        $this->assertSame(1, Conversation::query()->where('user_id', $user->id)->count());
    }
}
