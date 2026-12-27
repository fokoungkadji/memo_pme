<?php

namespace Tests\Feature\Assistant;

use App\Livewire\Assistant\ConversationList;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Liste des conversations (tâche 21.4) : tri, pagination, une seule requête, état vide, conversation ouverte,
 * échappement des titres, et sa place dans la page du chat.
 */
class ConversationListTest extends TestCase
{
    use PreparesChat;
    use RefreshDatabase;

    private function conversation(User $user, string $title, string $updatedAt): Conversation
    {
        return Conversation::factory()->for($user)->create(['title' => $title, 'updated_at' => $updatedAt]);
    }

    public function test_it_lists_the_conversations_from_the_most_recent_activity_to_the_oldest(): void
    {
        $user = User::factory()->create();
        $this->conversation($user, 'Ancienne', '2026-12-01 10:00:00');
        $this->conversation($user, 'Récente', '2026-12-20 10:00:00');
        $this->conversation($user, 'Au milieu', '2026-12-10 10:00:00');

        Livewire::actingAs($user)->test(ConversationList::class)
            ->assertSeeInOrder(['Récente', 'Au milieu', 'Ancienne']);
    }

    public function test_conversations_with_the_same_date_are_ordered_by_identifier_descending(): void
    {
        $user = User::factory()->create();
        $this->conversation($user, 'Première créée', '2026-12-01 10:00:00');
        $this->conversation($user, 'Seconde créée', '2026-12-01 10:00:00');

        Livewire::actingAs($user)->test(ConversationList::class)
            ->assertSeeInOrder(['Seconde créée', 'Première créée']);
    }

    public function test_it_lists_only_the_conversations_of_the_account(): void
    {
        $user = User::factory()->create();
        $this->conversation($user, 'La mienne', '2026-12-01 10:00:00');
        $this->conversation(User::factory()->create(), 'Celle d’un autre', '2026-12-02 10:00:00');

        Livewire::actingAs($user)->test(ConversationList::class)
            ->assertSee('La mienne')
            ->assertDontSee('Celle d’un autre');
    }

    public function test_the_open_conversation_is_highlighted_and_the_others_are_not(): void
    {
        $user = User::factory()->create();
        $open = $this->conversation($user, 'Ouverte', '2026-12-02 10:00:00');
        $other = $this->conversation($user, 'Autre', '2026-12-01 10:00:00');

        $html = Livewire::actingAs($user)->test(ConversationList::class, ['currentId' => $open->id])->html();

        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('#<a [^>]*href="'.preg_quote(route('assistant.conversation', $open), '#').'"[^>]*aria-current="page"#', $html);
        $this->assertDoesNotMatchRegularExpression('#<a [^>]*href="'.preg_quote(route('assistant.conversation', $other), '#').'"[^>]*aria-current#', $html);
    }

    public function test_a_new_conversation_page_marks_the_new_conversation_link_as_current(): void
    {
        $user = User::factory()->create();
        $this->conversation($user, 'Une conversation', '2026-12-02 10:00:00');

        $html = Livewire::actingAs($user)->test(ConversationList::class)->html();

        $this->assertMatchesRegularExpression('#<a [^>]*href="'.preg_quote(route('assistant'), '#').'"[^>]*aria-current="page"#', $html);
        $this->assertStringContainsString('Nouvelle conversation', $html);
    }

    public function test_an_empty_list_shows_an_empty_state_and_keeps_the_new_conversation_link(): void
    {
        Livewire::actingAs(User::factory()->create())->test(ConversationList::class)
            ->assertSee('Aucune conversation')
            ->assertSee('Nouvelle conversation')
            ->assertDontSee('Afficher plus');
    }

    public function test_a_conversation_without_a_title_gets_a_neutral_name(): void
    {
        $user = User::factory()->create();
        Conversation::factory()->for($user)->create(['title' => null]);

        Livewire::actingAs($user)->test(ConversationList::class)->assertSee('Conversation sans titre');
    }

    public function test_it_shows_a_first_page_then_more_on_demand(): void
    {
        $user = User::factory()->create();

        foreach (range(1, ConversationList::PAGE_SIZE + 5) as $number) {
            $this->conversation($user, sprintf('Sujet n°%03d', $number), now()->subMinutes(100 - $number)->toDateTimeString());
        }

        $test = Livewire::actingAs($user)->test(ConversationList::class)
            ->assertSee('Afficher plus')
            ->assertSee('Sujet n°'.sprintf('%03d', ConversationList::PAGE_SIZE + 5))
            ->assertDontSee('Sujet n°001');

        $this->assertSame(ConversationList::PAGE_SIZE, substr_count($test->html(), 'data-conversation-row'));

        $test->call('showMore')
            ->assertSee('Sujet n°001')
            ->assertDontSee('Afficher plus');

        $this->assertSame(ConversationList::PAGE_SIZE + 5, substr_count($test->html(), 'data-conversation-row'));
    }

    public function test_the_page_size_cannot_be_changed_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs(User::factory()->create())->test(ConversationList::class)->set('limit', 10_000);
    }

    public function test_the_list_costs_the_same_number_of_queries_whatever_its_length(): void
    {
        $few = User::factory()->create();
        $many = User::factory()->create();
        Conversation::factory()->for($few)->count(2)->create();
        Conversation::factory()->for($many)->count(ConversationList::PAGE_SIZE)->create();

        $count = function (User $user): int {
            $this->actingAs($user);
            DB::enableQueryLog();
            Livewire::test(ConversationList::class);
            $queries = count(DB::getQueryLog());
            DB::flushQueryLog();
            DB::disableQueryLog();

            return $queries;
        };

        $fewQueries = $count($few);
        $manyQueries = $count($many);

        $this->assertSame($fewQueries, $manyQueries, 'Le nombre de requêtes ne doit pas dépendre du nombre de conversations.');
        $this->assertLessThanOrEqual(2, $manyQueries);
    }

    public function test_the_list_reads_the_conversations_in_one_query_without_loading_every_column(): void
    {
        $user = User::factory()->create();
        Conversation::factory()->for($user)->count(3)->create();
        $this->actingAs($user);

        DB::enableQueryLog();
        Livewire::test(ConversationList::class);
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'from `conversations`'));
        DB::flushQueryLog();
        DB::disableQueryLog();

        $this->assertCount(1, $queries);
        $this->assertStringNotContainsString('select *', $queries->first());
    }

    public function test_a_title_is_escaped_and_never_becomes_markup(): void
    {
        $user = User::factory()->create();
        Conversation::factory()->for($user)->create(['title' => '<script>alert(1)</script><img src=x onerror=alert(2)>']);

        $html = Livewire::actingAs($user)->test(ConversationList::class)->html();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_the_list_is_refreshed_when_the_chat_announces_an_updated_conversation(): void
    {
        $user = User::factory()->create();
        $test = Livewire::actingAs($user)->test(ConversationList::class)->assertDontSee('Créée entre-temps');

        $this->conversation($user, 'Créée entre-temps', now()->toDateTimeString());

        $test->dispatch('conversation-updated')->assertSee('Créée entre-temps');
    }

    public function test_each_link_goes_to_its_conversation_and_asks_for_confirmation_while_an_answer_is_running(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversation($user, 'Cliquable', '2026-12-02 10:00:00');

        $html = Livewire::actingAs($user)->test(ConversationList::class)->html();

        $this->assertMatchesRegularExpression('#<a [^>]*href="'.preg_quote(route('assistant.conversation', $conversation), '#').'"[^>]*data-leave-link#', $html);
        $this->assertMatchesRegularExpression('#<a [^>]*href="'.preg_quote(route('assistant'), '#').'"[^>]*data-leave-link#', $html);
    }

    public function test_the_chat_page_embeds_the_list_the_drawer_button_and_the_leave_confirmation(): void
    {
        $user = $this->chatUser();
        $this->conversation($user, 'Dans la page', '2026-12-02 10:00:00');

        $html = $this->actingAs($user)->get(route('assistant'))->assertOk()->getContent();

        $this->assertStringContainsString('id="conversation-list"', $html);
        $this->assertStringContainsString('Dans la page', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*aria-controls="conversation-list"[^>]*>/', $html);
        $this->assertStringContainsString('id="leave-conversation-dialog"', $html);
        $this->assertStringContainsString('id="delete-conversation-dialog"', $html);
        $this->assertStringContainsString('x-on:keydown.escape="onEscape($event)"', $html);
    }

    public function test_the_new_conversation_link_is_always_available_even_on_a_new_conversation(): void
    {
        $html = $this->actingAs($this->chatUser())->get(route('assistant'))->assertOk()->getContent();

        // Un lien dans l'en-tête (mobile) et un dans la liste (tiroir ou panneau).
        $this->assertSame(2, preg_match_all('#<a [^>]*href="'.preg_quote(route('assistant'), '#').'"[^>]*data-leave-link#', $html));
    }
}
