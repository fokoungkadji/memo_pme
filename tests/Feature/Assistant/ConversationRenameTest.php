<?php

namespace Tests\Feature\Assistant;

use App\Livewire\Assistant\ConversationList;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Renommage sur place d'une conversation (tâche 21.4) : titre valide, vide, trop long, texte hostile,
 * date de dernière activité intacte, aucune ligne de journal, limite de débit. L'action rend '' si c'est
 * fait, sinon le message d'erreur affiché dans la ligne.
 */
class ConversationRenameTest extends TestCase
{
    use RefreshDatabase;

    private const string ACTIVITY_DATE = '2026-12-01 10:00:00';

    private function conversationOf(User $user, ?string $title = 'Ancien titre'): Conversation
    {
        return Conversation::factory()->for($user)->create(['title' => $title, 'updated_at' => self::ACTIVITY_DATE]);
    }

    public function test_a_valid_title_is_saved_and_the_action_returns_nothing(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user);

        Livewire::actingAs($user)->test(ConversationList::class)
            ->call('rename', $conversation->id, 'Plafond des repas')
            ->assertReturned('')
            ->assertSee('Plafond des repas');

        $this->assertSame('Plafond des repas', $conversation->fresh()->title);
    }

    public function test_renaming_keeps_the_date_of_the_last_activity(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user);

        Livewire::actingAs($user)->test(ConversationList::class)->call('rename', $conversation->id, 'Nouveau titre');

        $this->assertSame(self::ACTIVITY_DATE, $conversation->fresh()->updated_at->toDateTimeString());
    }

    public function test_a_conversation_without_a_title_can_be_given_one(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user, null);

        Livewire::actingAs($user)->test(ConversationList::class)
            ->call('rename', $conversation->id, 'Enfin un titre')
            ->assertReturned('');

        $this->assertSame('Enfin un titre', $conversation->fresh()->title);
    }

    public function test_the_title_is_put_on_one_line_with_single_spaces(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user);

        Livewire::actingAs($user)->test(ConversationList::class)
            ->call('rename', $conversation->id, "  Congés \n\t payés\u{00A0}2026  ");

        $this->assertSame('Congés payés 2026', $conversation->fresh()->title);
    }

    public function test_an_empty_title_is_refused_and_the_old_one_is_kept(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user);
        $test = Livewire::actingAs($user)->test(ConversationList::class);

        // Vide, espaces, retours à la ligne, espace insécable, espace de largeur nulle : aucun texte visible.
        foreach (['', '    ', "\n\n", "\u{00A0}", "\u{200B}\u{200B}", " \u{200B} \t"] as $blank) {
            $test->call('rename', $conversation->id, $blank)->assertReturned(__('assistant.history.title_required'));
        }

        $this->assertSame('Ancien titre', $conversation->fresh()->title);
    }

    public function test_a_title_over_the_maximum_is_refused_and_one_at_the_maximum_is_accepted(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user);
        $test = Livewire::actingAs($user)->test(ConversationList::class);
        $max = ConversationList::TITLE_MAX_CHARACTERS;

        $test->call('rename', $conversation->id, str_repeat('a', $max + 1))
            ->assertReturned(__('assistant.history.title_too_long', ['max' => $max]));
        $this->assertSame('Ancien titre', $conversation->fresh()->title);

        // Le maximum compte des caractères, pas des octets.
        $test->call('rename', $conversation->id, str_repeat('é', $max))->assertReturned('');
        $this->assertSame(str_repeat('é', $max), $conversation->fresh()->title);
    }

    public function test_a_hostile_title_is_kept_as_text_and_rendered_escaped(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user);
        $hostile = '<script>alert(1)</script><img src=x onerror=alert(2)>';

        $html = Livewire::actingAs($user)->test(ConversationList::class)
            ->call('rename', $conversation->id, $hostile)
            ->assertReturned('')
            ->html();

        $this->assertSame($hostile, $conversation->fresh()->title);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function test_renaming_writes_nothing_in_the_activity_journal(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user);

        Livewire::actingAs($user)->test(ConversationList::class)
            ->call('rename', $conversation->id, 'Titre confidentiel du dossier Durand');

        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_the_other_conversations_of_the_account_are_left_alone(): void
    {
        $user = User::factory()->create();
        $renamed = $this->conversationOf($user);
        $other = $this->conversationOf($user, 'Un autre sujet');

        Livewire::actingAs($user)->test(ConversationList::class)->call('rename', $renamed->id, 'Nouveau');

        $this->assertSame('Un autre sujet', $other->fresh()->title);
    }

    public function test_renaming_is_limited_per_minute_and_says_when_to_retry(): void
    {
        $user = User::factory()->create();
        $conversation = $this->conversationOf($user);
        $test = Livewire::actingAs($user)->test(ConversationList::class);

        foreach (range(1, ConversationList::ACTIONS_PER_MINUTE) as $number) {
            $test->call('rename', $conversation->id, 'Titre '.$number)->assertReturned('');
        }

        $test->call('rename', $conversation->id, 'Un de trop')
            ->assertReturned(fn (string $message): bool => $message !== '' && str_contains($message, 'Réessayez'));

        $this->assertSame('Titre '.ConversationList::ACTIONS_PER_MINUTE, $conversation->fresh()->title);

        RateLimiter::clear('conversation-actions:'.$user->id);
    }

    public function test_the_rename_form_validates_with_enter_and_cancels_with_escape_without_stopping_the_answer(): void
    {
        $user = User::factory()->create();
        $this->conversationOf($user);

        $html = Livewire::actingAs($user)->test(ConversationList::class)->html();

        // Entrée : envoi du formulaire ; Échap : annule et s'arrête là (sinon il arrêterait la réponse en cours).
        $this->assertStringContainsString('x-on:submit.prevent="save()"', $html);
        $this->assertStringContainsString('x-on:keydown.escape.stop="cancel()"', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*maxlength="'.ConversationList::TITLE_MAX_CHARACTERS.'"/', $html);
        $this->assertStringContainsString('Entrée pour valider, Échap pour annuler.', $html);
        $this->assertMatchesRegularExpression('/<label[^>]*for="rename-\d+"[^>]*class="sr-only"/', $html);
    }
}
