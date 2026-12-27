<?php

namespace Tests\Feature\Assistant;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Enums\ReservationPhase;
use App\Exceptions\ConversationAnswerInProgressException;
use App\Livewire\Assistant\ConversationList;
use App\Models\ActivityLog;
use App\Models\AiRequest;
use App\Models\Conversation;
use App\Models\CreditReservation;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\User;
use App\Services\ConversationDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Suppression d'une conversation (tâche 21.4) : ce qui disparaît, ce qui reste, et le refus pendant
 * une réponse en cours (réservation au signe de vie récent seulement).
 */
class ConversationDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function service(): ConversationDeletionService
    {
        return $this->app->make(ConversationDeletionService::class);
    }

    public function test_it_deletes_the_conversation_its_messages_and_their_sources(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create(['title' => 'Plafond des repas']);
        Message::factory()->for($conversation)->create();
        $answer = Message::factory()->for($conversation)->assistant()->create();
        MessageSource::factory()->for($answer, 'message')->create();

        $this->service()->delete($user, $conversation);

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('message_sources', 0);
    }

    public function test_it_keeps_the_cost_tracking_rows_without_a_message_and_the_credit_reservations(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();
        $reservation = CreditReservation::factory()->for($user)->confirmed()->create(['settled_at' => now()->subMinute()]);
        $answer = Message::factory()->for($conversation)->assistant()->create();
        $answer->forceFill(['credit_reservation_id' => $reservation->id])->save();
        $aiRequest = AiRequest::factory()->for($user)->create(['message_id' => $answer->id]);

        $this->service()->delete($user, $conversation);

        $this->assertDatabaseHas('ai_requests', ['id' => $aiRequest->id, 'user_id' => $user->id, 'message_id' => null]);
        $this->assertDatabaseHas('credit_reservations', ['id' => $reservation->id, 'user_id' => $user->id]);
    }

    public function test_it_does_not_touch_another_conversation_of_the_same_account(): void
    {
        $user = User::factory()->create();
        $deleted = Conversation::factory()->for($user)->create();
        $kept = Conversation::factory()->for($user)->create();
        Message::factory()->for($kept)->create();

        $this->service()->delete($user, $deleted);

        $this->assertDatabaseHas('conversations', ['id' => $kept->id]);
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_the_journal_line_holds_the_identifier_only_never_a_title_or_a_content(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create(['title' => 'Titre secret du client Durand']);
        Message::factory()->for($conversation)->create(['content' => 'Contenu secret de la question']);

        $this->service()->delete($user, $conversation);

        $log = ActivityLog::query()->where('action', ActivityAction::ConversationDeleted->value)->sole();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame(ActivitySubject::Conversation, $log->subject_type);
        $this->assertSame($conversation->id, $log->subject_id);
        $this->assertNull($log->subject_label);

        $rows = json_encode(ActivityLog::query()->toBase()->get()->all(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secret', $rows);
        $this->assertStringNotContainsString('Durand', $rows);
    }

    public function test_it_refuses_while_an_answer_is_in_progress_and_deletes_nothing(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();
        Message::factory()->for($conversation)->create();
        CreditReservation::factory()->for($user)->create();

        try {
            $this->service()->delete($user, $conversation);
            $this->fail('La suppression aurait dû être refusée.');
        } catch (ConversationAnswerInProgressException $exception) {
            $this->assertSame(__('assistant.history.delete_in_progress'), $exception->getMessage());
        }

        $this->assertDatabaseHas('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseCount('messages', 1);
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::ConversationDeleted->value)->count());
    }

    public function test_a_dead_reservation_with_an_expired_sign_of_life_does_not_block_the_deletion(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();
        // Processus tué ou onglet perdu : la réservation est restée « reserved », sans signe de vie récent,
        // et `ai:release-stale-reservations` ne l'a pas encore réglée.
        CreditReservation::factory()->for($user)->create([
            'alive_until' => now()->subSecond(),
            'abandon_after' => now()->addSeconds(ReservationPhase::Streaming->abandonSeconds()),
        ]);

        $this->service()->delete($user, $conversation);

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
    }

    public function test_a_settled_reservation_or_the_reservation_of_another_account_does_not_block_it(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();
        CreditReservation::factory()->for($user)->confirmed()->create(['settled_at' => now()->subMinute()]);
        CreditReservation::factory()->for(User::factory())->create();

        $this->service()->delete($user, $conversation);

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
    }

    public function test_it_refuses_while_the_answer_that_was_just_settled_is_still_being_recorded(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();
        CreditReservation::factory()->for($user)->confirmed()->create(['settled_at' => now()->subSecond()]);

        $this->expectException(ConversationAnswerInProgressException::class);

        try {
            $this->service()->delete($user, $conversation);
        } finally {
            $this->assertDatabaseHas('conversations', ['id' => $conversation->id]);
        }
    }

    public function test_the_list_deletes_a_conversation_and_returns_nothing(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create(['title' => 'À supprimer']);
        $kept = Conversation::factory()->for($user)->create(['title' => 'À garder']);

        Livewire::actingAs($user)->test(ConversationList::class)
            ->call('delete', $conversation->id)
            ->assertReturned('')
            ->assertNoRedirect()
            ->assertDontSee('À supprimer')
            ->assertSee('À garder');

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseHas('conversations', ['id' => $kept->id]);
    }

    public function test_deleting_the_open_conversation_goes_back_to_a_new_conversation(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();

        Livewire::actingAs($user)->test(ConversationList::class, ['currentId' => $conversation->id])
            ->call('delete', $conversation->id)
            ->assertReturned('')
            ->assertRedirect(route('assistant'));
    }

    public function test_the_list_returns_the_in_progress_message_and_keeps_the_conversation(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();
        CreditReservation::factory()->for($user)->create();

        Livewire::actingAs($user)->test(ConversationList::class, ['currentId' => $conversation->id])
            ->call('delete', $conversation->id)
            ->assertReturned(__('assistant.history.delete_in_progress'))
            ->assertNoRedirect();

        $this->assertDatabaseHas('conversations', ['id' => $conversation->id]);
    }

    public function test_the_list_deletes_after_the_sign_of_life_of_a_dead_reservation_has_expired(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();
        CreditReservation::factory()->for($user)->create(['alive_until' => now()->subMinute()]);

        Livewire::actingAs($user)->test(ConversationList::class)->call('delete', $conversation->id)->assertReturned('');

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
    }

    public function test_the_confirmation_dialog_says_what_is_lost_and_is_outside_the_transformed_panel(): void
    {
        $user = User::factory()->create();
        Conversation::factory()->for($user)->create();

        $html = Livewire::actingAs($user)->test(ConversationList::class)->html();

        $this->assertStringContainsString('Cette conversation et ses réponses seront supprimées définitivement.', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertGreaterThan(strpos($html, '</nav>'), strpos($html, 'id="delete-conversation-dialog"'), 'La fenêtre ne doit pas être dans le panneau (position: fixed sous un parent transformé).');
    }
}
