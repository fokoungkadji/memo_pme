<?php

namespace Tests\Feature\Assistant;

use App\Livewire\Assistant\Chat;
use App\Livewire\Assistant\ConversationList;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Droits sur l'historique (tâche 21.4) : renommer, supprimer et ouvrir passent par la `ConversationPolicy`, et
 * la conversation d'un autre compte (administrateur compris) donne la même 404 qu'une conversation qui n'existe
 * pas. Les actions sont jouées par de vraies requêtes de mise à jour : `Livewire::test()` relance l'exception.
 */
class ConversationHistoryAccessTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function visitors(): array
    {
        return [
            'un autre compte' => ['user'],
            'un administrateur' => ['admin'],
        ];
    }

    private function visitor(string $kind): User
    {
        return $kind === 'admin' ? User::factory()->admin()->create() : User::factory()->create();
    }

    /**
     * Joue une action du composant de la liste comme le ferait le navigateur de `$visitor`.
     *
     * @param  list<mixed>  $params
     */
    private function forgedCall(User $visitor, string $method, array $params): TestResponse
    {
        $this->actingAs($visitor);
        $snapshot = Livewire::test(ConversationList::class)->snapshot;

        return $this->postJson(Livewire::getUpdateUri(), ['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => [['path' => '', 'method' => $method, 'params' => $params]],
        ]]], ['X-Livewire' => 'true']);
    }

    #[DataProvider('visitors')]
    public function test_renaming_the_conversation_of_someone_else_gives_a_404_and_changes_nothing(string $kind): void
    {
        $owner = User::factory()->create();
        $conversation = Conversation::factory()->for($owner)->create(['title' => 'Titre privé']);

        $this->forgedCall($this->visitor($kind), 'rename', [$conversation->id, 'Piraté'])->assertNotFound();

        $this->assertSame('Titre privé', $conversation->fresh()->title);
    }

    #[DataProvider('visitors')]
    public function test_deleting_the_conversation_of_someone_else_gives_a_404_and_deletes_nothing(string $kind): void
    {
        $owner = User::factory()->create();
        $conversation = Conversation::factory()->for($owner)->create();
        Message::factory()->for($conversation)->create();

        $this->forgedCall($this->visitor($kind), 'delete', [$conversation->id])->assertNotFound();

        $this->assertDatabaseHas('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_a_conversation_that_does_not_exist_gives_the_same_404(): void
    {
        $this->forgedCall(User::factory()->create(), 'delete', [999_999])->assertNotFound();
        $this->forgedCall(User::factory()->create(), 'rename', [999_999, 'Titre'])->assertNotFound();
    }

    #[DataProvider('visitors')]
    public function test_the_page_of_a_conversation_of_someone_else_gives_a_404(string $kind): void
    {
        $conversation = Conversation::factory()->for(User::factory()->create())->create();

        $this->actingAs($this->visitor($kind))
            ->get(route('assistant.conversation', $conversation))
            ->assertNotFound();
    }

    #[DataProvider('visitors')]
    public function test_the_list_never_shows_the_conversations_of_someone_else(string $kind): void
    {
        Conversation::factory()->for(User::factory()->create())->create(['title' => 'Secret du voisin']);

        Livewire::actingAs($this->visitor($kind))->test(ConversationList::class)->assertDontSee('Secret du voisin');
    }

    public function test_a_forged_current_identifier_opens_nothing_and_deletes_nothing_else(): void
    {
        $user = User::factory()->create();
        $mine = Conversation::factory()->for($user)->create();
        $foreign = Conversation::factory()->for(User::factory()->create())->create(['title' => 'Secret du voisin']);

        Livewire::actingAs($user)->test(ConversationList::class, ['currentId' => $foreign->id])
            ->assertDontSee('Secret du voisin')
            ->call('delete', $mine->id)
            ->assertReturned('')
            ->assertNoRedirect();

        $this->assertDatabaseHas('conversations', ['id' => $foreign->id]);
    }

    public function test_a_deactivated_account_is_refused_even_on_its_own_conversations(): void
    {
        $user = User::factory()->inactive()->create();
        $conversation = Conversation::factory()->for($user)->create(['title' => 'Mienne']);

        Livewire::actingAs($user)->test(ConversationList::class)->call('rename', $conversation->id, 'Autre')->assertForbidden();
        Livewire::actingAs($user)->test(ConversationList::class)->call('delete', $conversation->id)->assertForbidden();

        $this->assertDatabaseHas('conversations', ['id' => $conversation->id, 'title' => 'Mienne']);
    }

    public function test_the_open_conversation_of_the_chat_cannot_be_swapped_from_the_browser(): void
    {
        $user = $this->chatUser();
        $mine = Conversation::factory()->for($user)->create();
        $foreign = Conversation::factory()->for(User::factory()->create())->create();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($user)->test(Chat::class, ['conversation' => $mine->id])->set('conversationId', $foreign->id);
    }

    public function test_the_pages_of_the_history_require_a_logged_in_account(): void
    {
        $this->get(route('assistant'))->assertRedirect(route('login'));
        $this->get(route('assistant.conversation', 1))->assertRedirect(route('login'));
    }
}
