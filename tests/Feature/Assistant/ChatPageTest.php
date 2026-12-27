<?php

namespace Tests\Feature\Assistant;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Enums\MessageStatus;
use App\Livewire\Assistant\Chat;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ChatPageTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    public function test_the_page_is_shown_with_its_composer_inside_the_application_layout(): void
    {
        $user = $this->chatUser();

        $this->actingAs($user)
            ->get(route('assistant'))
            ->assertOk()
            ->assertSee('<title>Assistant — ', false)
            ->assertSeeInOrder(['<h1', 'Assistant', '</h1>'], false)
            ->assertSee('id="question"', false)
            ->assertSee('data-max-characters="'.config('ai.questions.max_characters').'"', false)
            ->assertSee('id="sidebar"', false);
    }

    public function test_the_composer_sends_with_enter_and_keeps_shift_enter_for_a_new_line(): void
    {
        $html = $this->actingAs($this->chatUser())->get(route('assistant'))->assertOk()->getContent();

        $this->assertStringContainsString('x-on:keydown.enter="onEnter($event)"', $html);
        $this->assertStringContainsString('x-on:submit.prevent="submit()"', $html);
        $this->assertMatchesRegularExpression('/<textarea[^>]*\brows="1"/', $html);
    }

    public function test_the_send_button_is_disabled_while_the_question_is_empty_or_being_sent(): void
    {
        $html = $this->actingAs($this->chatUser())->get(route('assistant'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<button[^>]*type="submit"[^>]*x-bind:disabled="blocked"|<button[^>]*x-bind:disabled="blocked"[^>]*type="submit"/', $html);
        $this->assertStringContainsString('x-bind:readonly="sending"', $html, 'La saisie est en lecture seule pendant l’envoi : un brouillon ne serait pas effacé par la réponse.');
    }

    public function test_the_sidebar_entry_is_current_on_the_assistant_and_on_a_conversation(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();

        $this->actingAs($user)->get(route('assistant'))
            ->assertSee('href="'.route('assistant').'" aria-current="page"', false);

        $this->actingAs($user)->get(route('assistant.conversation', $conversation))
            ->assertOk()
            ->assertSee('href="'.route('assistant').'" aria-current="page"', false);
    }

    public function test_the_page_requires_a_logged_in_user_with_a_verified_email(): void
    {
        $this->get(route('assistant'))->assertRedirect(route('login'));
        $this->get(route('assistant.conversation', 1))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('assistant'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_a_first_visit_offers_generic_clickable_examples_that_only_fill_the_input(): void
    {
        $html = $this->actingAs($this->chatUser())->get(route('assistant'))->assertOk()->getContent();

        foreach (__('assistant.chat.examples') as $example) {
            $this->assertStringContainsString('data-question="'.e($example).'"', $html);
        }

        $this->assertCount(4, __('assistant.chat.examples'));
        $this->assertStringContainsString('x-on:click="useExample($event)"', $html);
    }

    public function test_the_examples_do_not_aim_at_a_specific_document(): void
    {
        $text = mb_strtolower(implode(' ', __('assistant.chat.examples')));

        foreach (['plafond', 'note de frais', 'télétravail', 'contrat'] as $specific) {
            $this->assertStringNotContainsString($specific, $text);
        }
    }

    public function test_a_page_without_any_document_explains_it_and_links_to_the_documents(): void
    {
        $user = $this->chatUser(withReadyDocument: false);

        $this->actingAs($user)->get(route('assistant'))
            ->assertOk()
            ->assertSee('Aucun document pour le moment')
            ->assertSee('href="'.route('documents.index').'"', false)
            ->assertDontSee('data-question=', false)
            ->assertSee('disabled', false);
    }

    public function test_documents_being_prepared_are_explained_and_the_page_refreshes_itself(): void
    {
        $user = $this->chatUser(withReadyDocument: false);
        Document::factory()->for($user)->create([
            'extraction_status' => ExtractionStatus::Completed,
            'indexing_status' => IndexingStatus::Processing,
            'indexed_at' => null,
        ]);

        $this->actingAs($user)->get(route('assistant'))
            ->assertOk()
            ->assertSee('Vos documents sont en préparation')
            ->assertSee('wire:poll', false)
            ->assertDontSee('data-question=', false);
    }

    public function test_documents_that_could_not_be_prepared_are_explained(): void
    {
        $user = $this->chatUser(withReadyDocument: false);
        Document::factory()->for($user)->failed()->create();

        $this->actingAs($user)->get(route('assistant'))
            ->assertOk()
            ->assertSee('Vos documents n’ont pas pu être préparés')
            ->assertSee('href="'.route('documents.index').'"', false)
            ->assertDontSee('data-question=', false);
    }

    public function test_a_ready_document_removes_the_empty_state(): void
    {
        $this->actingAs($this->chatUser())->get(route('assistant'))
            ->assertOk()
            ->assertDontSee('Aucun document pour le moment')
            ->assertDontSee('Vos documents sont en préparation');
    }

    public function test_a_conversation_shows_its_messages_in_order_with_the_roles_told_apart(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        Message::factory()->for($conversation)->create(['content' => 'Première question']);
        Message::factory()->for($conversation)->assistant()->create(['content' => 'Première réponse']);
        Message::factory()->for($conversation)->create(['content' => 'Seconde question']);

        $this->actingAs($user)->get(route('assistant.conversation', $conversation))
            ->assertOk()
            ->assertSeeInOrder(['Première question', 'Première réponse', 'Seconde question'])
            ->assertSee('data-role="user"', false)
            ->assertSee('data-role="assistant"', false)
            ->assertSee('data-has-messages="true"', false)
            ->assertDontSee('data-question=', false);
    }

    public function test_message_content_is_escaped(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        Message::factory()->for($conversation)->assistant()->create(['content' => '<script>alert(1)</script><b>gras</b>']);

        $this->actingAs($user)->get(route('assistant.conversation', $conversation))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>gras</b>', false)
            ->assertSee('&lt;b&gt;gras&lt;/b&gt;', false);
    }

    public function test_a_failed_or_interrupted_answer_shows_its_french_message(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        Message::factory()->for($conversation)->create(['content' => 'Une question']);
        $failed = Message::factory()->for($conversation)->assistant()->create(['content' => '']);
        $failed->forceFill(['status' => MessageStatus::Failed, 'error_message' => 'L’assistant n’a pas pu répondre. Réessayez dans un instant.'])->save();
        $interrupted = Message::factory()->for($conversation)->assistant()->create(['content' => 'Début de réponse']);
        $interrupted->forceFill(['status' => MessageStatus::Interrupted, 'error_message' => 'Le service a été interrompu.'])->save();

        $this->actingAs($user)->get(route('assistant.conversation', $conversation))
            ->assertOk()
            ->assertSee('L’assistant n’a pas pu répondre. Réessayez dans un instant.')
            ->assertSee('Début de réponse')
            ->assertSee('Réponse interrompue');
    }

    public function test_the_conversation_of_another_account_is_a_404_even_for_an_administrator(): void
    {
        $owner = $this->chatUser();
        $conversation = Conversation::factory()->for($owner)->create();
        Message::factory()->for($conversation)->create(['content' => 'Question confidentielle']);

        $this->actingAs($this->chatUser())->get(route('assistant.conversation', $conversation))->assertNotFound();

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('assistant.conversation', $conversation))->assertNotFound();
    }

    public function test_an_unknown_or_oversized_conversation_id_is_a_404(): void
    {
        $user = $this->chatUser();

        $this->actingAs($user)->get(route('assistant.conversation', 987654))->assertNotFound();
        $this->actingAs($user)->get('/assistant/99999999999999999999')->assertNotFound();
        $this->actingAs($user)->get('/assistant/abc')->assertNotFound();
    }

    public function test_the_conversation_cannot_be_swapped_from_the_browser(): void
    {
        $user = $this->chatUser();
        $other = Conversation::factory()->for($this->chatUser())->create();
        $mine = Conversation::factory()->for($user)->create();

        $this->actingAs($user);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Chat::class, ['conversation' => $mine->id])->set('conversationId', $other->id);
    }

    public function test_the_new_conversation_link_is_offered_on_every_page_of_the_chat(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();

        $this->actingAs($user)->get(route('assistant.conversation', $conversation))
            ->assertSee('Nouvelle conversation');
        $this->actingAs($user)->get(route('assistant'))
            ->assertSee('Nouvelle conversation');
    }

    public function test_a_long_conversation_offers_its_previous_messages_instead_of_hiding_them(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        Message::factory()->for($conversation)->count(Chat::MESSAGES_PAGE + 1)->create();

        $this->actingAs($user)->get(route('assistant.conversation', $conversation))
            ->assertOk()
            ->assertSee('Afficher les messages précédents')
            ->assertDontSee('derniers messages de cette conversation');

        $short = Conversation::factory()->for($user)->create();
        Message::factory()->for($short)->count(Chat::MESSAGES_PAGE)->create();

        $this->actingAs($user)->get(route('assistant.conversation', $short))
            ->assertOk()
            ->assertDontSee('Afficher les messages précédents');
    }

    public function test_an_existing_conversation_refreshes_itself_while_documents_are_being_prepared(): void
    {
        $user = $this->chatUser(withReadyDocument: false);
        Document::factory()->for($user)->create([
            'extraction_status' => ExtractionStatus::Completed,
            'indexing_status' => IndexingStatus::Processing,
            'indexed_at' => null,
        ]);
        $conversation = Conversation::factory()->for($user)->create();
        Message::factory()->for($conversation)->create(['content' => 'Une question']);

        $this->actingAs($user)->get(route('assistant.conversation', $conversation))
            ->assertOk()
            ->assertSee('wire:poll', false)
            ->assertSee('Vos documents sont en cours de préparation');
    }
}
