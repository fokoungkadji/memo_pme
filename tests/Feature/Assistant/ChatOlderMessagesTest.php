<?php

namespace Tests\Feature\Assistant;

use App\Enums\MessageRole;
use App\Livewire\Assistant\Chat;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pagination de l'historique d'une conversation (tâche 21.4) : les derniers messages à l'ouverture, une page de
 * messages plus anciens à la demande, un plafond, et un repère que le navigateur ne peut pas falsifier.
 * La position de lecture (aucun saut) est gardée par le navigateur : vérifiée dans Chrome.
 */
class ChatOlderMessagesTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    /**
     * Crée `$count` messages numérotés (« msg-0001-fin » est le plus ancien), alternant question et réponse.
     */
    private function messages(Conversation $conversation, int $count): void
    {
        $rows = [];

        for ($number = 1; $number <= $count; $number++) {
            $rows[] = [
                'conversation_id' => $conversation->id,
                'role' => $number % 2 === 1 ? MessageRole::User->value : MessageRole::Assistant->value,
                'content' => sprintf('msg-%04d-fin', $number),
                'created_at' => now()->subSeconds($count - $number),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('messages')->insert($chunk);
        }
    }

    private function chat(User $user, Conversation $conversation): Testable
    {
        return Livewire::actingAs($user)->test(Chat::class, ['conversation' => $conversation->id]);
    }

    private function shownMessages(string $html): int
    {
        return substr_count($html, 'data-message-item="');
    }

    public function test_a_long_conversation_opens_on_its_latest_messages_with_a_button_for_the_previous_ones(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, 100);

        $test = $this->chat($user, $conversation)
            ->assertSee('msg-0100-fin')
            ->assertSee('msg-'.sprintf('%04d', 100 - Chat::MESSAGES_PAGE + 1).'-fin')
            ->assertDontSee('msg-'.sprintf('%04d', 100 - Chat::MESSAGES_PAGE).'-fin')
            ->assertSee('Afficher les messages précédents');

        $this->assertSame(Chat::MESSAGES_PAGE, $this->shownMessages($test->html()));
        $this->assertStringContainsString('data-load-older', $test->html());
    }

    public function test_a_short_conversation_has_no_button(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, Chat::MESSAGES_PAGE);

        $test = $this->chat($user, $conversation)->assertDontSee('Afficher les messages précédents');

        $this->assertSame(Chat::MESSAGES_PAGE, $this->shownMessages($test->html()));
        $this->assertStringNotContainsString('data-load-older', $test->html());
    }

    public function test_one_more_message_than_the_page_shows_the_button(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, Chat::MESSAGES_PAGE + 1);

        $this->chat($user, $conversation)->assertSee('Afficher les messages précédents')->assertDontSee('msg-0001-fin');
    }

    public function test_loading_the_previous_messages_adds_a_page_and_returns_how_many(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, 100);

        $test = $this->chat($user, $conversation)
            ->call('loadOlder')
            ->assertReturned(Chat::MESSAGES_PAGE)
            ->assertSee('msg-'.sprintf('%04d', 100 - 2 * Chat::MESSAGES_PAGE + 1).'-fin')
            ->assertDontSee('msg-'.sprintf('%04d', 100 - 2 * Chat::MESSAGES_PAGE).'-fin')
            ->assertSee('Afficher les messages précédents');

        $this->assertSame(2 * Chat::MESSAGES_PAGE, $this->shownMessages($test->html()));

        // Il en reste 20 : la dernière page est plus courte, puis le bouton disparaît.
        $test->call('loadOlder')->assertReturned(100 - 2 * Chat::MESSAGES_PAGE)
            ->assertSee('msg-0001-fin')
            ->assertDontSee('Afficher les messages précédents');
        $this->assertSame(100, $this->shownMessages($test->html()));

        $test->call('loadOlder')->assertReturned(0);
    }

    public function test_the_messages_are_shown_from_the_oldest_to_the_newest_after_loading_older_ones(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, 60);

        $this->chat($user, $conversation)
            ->call('loadOlder')
            ->assertSeeInOrder(['msg-0001-fin', 'msg-0002-fin', 'msg-0030-fin', 'msg-0060-fin']);
    }

    public function test_a_new_message_does_not_push_the_loaded_older_ones_off_the_screen(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, 60);

        $test = $this->chat($user, $conversation)->call('loadOlder')->assertSee('msg-0001-fin');

        Message::factory()->for($conversation)->create(['content' => 'msg-0061-fin']);
        Message::factory()->for($conversation)->assistant()->create(['content' => 'msg-0062-fin']);

        $test->call('$refresh')->assertSee('msg-0001-fin')->assertSee('msg-0062-fin');
        $this->assertSame(62, $this->shownMessages($test->html()));
    }

    public function test_the_number_of_messages_shown_together_is_capped(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, Chat::MESSAGES_MAX + 50);

        $test = $this->chat($user, $conversation);
        $loaded = 0;

        while (($count = (int) $test->call('loadOlder')->effects['returns'][0]) > 0) {
            $loaded += $count;
        }

        $this->assertSame(Chat::MESSAGES_MAX, $this->shownMessages($test->html()));
        $this->assertSame(Chat::MESSAGES_MAX - Chat::MESSAGES_PAGE, $loaded);
        $this->assertStringNotContainsString('data-load-older', $test->html());
        $test->assertSee('Seuls les '.Chat::MESSAGES_MAX.' derniers messages');
    }

    public function test_messages_added_after_loading_older_ones_never_push_the_window_past_the_cap(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, Chat::MESSAGES_MAX + 50);

        $test = $this->chat($user, $conversation);
        $test->call('loadOlder');
        $this->messages($conversation, Chat::MESSAGES_MAX);
        $test->call('$refresh');

        $this->assertSame(Chat::MESSAGES_MAX, $this->shownMessages($test->html()));
    }

    public function test_loading_older_messages_is_rate_limited_per_account(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, 500);
        $test = $this->chat($user, $conversation);

        for ($i = 0; $i < 30; $i++) {
            $test->call('loadOlder');
        }

        $this->assertSame(0, (int) $test->call('loadOlder')->effects['returns'][0]);
    }

    public function test_the_starting_point_cannot_be_set_from_the_browser(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $this->chat($user, $conversation)->set('messagesFromId', 1);
    }

    public function test_a_new_conversation_has_nothing_older_to_load(): void
    {
        Livewire::actingAs($this->chatUser())->test(Chat::class)->call('loadOlder')->assertReturned(0);
    }

    public function test_only_the_messages_of_the_open_conversation_are_loaded(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $other = Conversation::factory()->for($user)->create();
        $this->messages($conversation, 50);
        Message::factory()->for($other)->create(['content' => 'autre-conversation']);

        $this->chat($user, $conversation)->call('loadOlder')->assertDontSee('autre-conversation');
    }

    public function test_each_message_is_a_reading_anchor_the_browser_can_keep_in_place(): void
    {
        $user = $this->chatUser();
        $conversation = Conversation::factory()->for($user)->create();
        $this->messages($conversation, 3);

        $html = $this->chat($user, $conversation)->html();

        $this->assertSame(3, preg_match_all('/<li [^>]*data-message-item="\d+"[^>]*tabindex="-1"/', $html));
        $this->assertStringContainsString('data-older-many=', $this->actingAs($user)->get(route('assistant.conversation', $conversation))->getContent());
    }
}
