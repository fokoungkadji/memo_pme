<?php

namespace Tests\Feature;

use App\Enums\SourceAvailability;
use App\Models\ActivityLog;
use App\Models\AiRequest;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CascadeDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_document_deletes_its_chunks_but_keeps_the_sources_of_old_answers(): void
    {
        $document = Document::factory()->create(['title' => 'Note de service']);
        $chunk = DocumentChunk::factory()->for($document)->create();
        $answer = Message::factory()->assistant()->create();
        MessageSource::factory()->for($answer, 'message')->forChunk($chunk)->create(['document_title' => 'Note de service', 'citation_number' => 2]);

        $document->delete();

        $this->assertDatabaseMissing('document_chunks', ['id' => $chunk->id]);
        $this->assertDatabaseHas('messages', ['id' => $answer->id]);
        $this->assertDatabaseHas('message_sources', [
            'message_id' => $answer->id,
            'document_chunk_id' => null,
            'document_id' => null,
            'document_title' => 'Note de service',
            'citation_number' => 2,
        ]);
        $this->assertSame(SourceAvailability::DocumentDeleted, $answer->sources()->firstOrFail()->availability());
    }

    public function test_deleting_the_answer_deletes_its_sources(): void
    {
        $answer = Message::factory()->assistant()->create();
        MessageSource::factory()->for($answer, 'message')->create();

        $answer->delete();

        $this->assertDatabaseCount('message_sources', 0);
    }

    public function test_deleting_a_conversation_deletes_its_messages(): void
    {
        $conversation = Conversation::factory()->create();
        $message = Message::factory()->for($conversation)->create();

        $conversation->delete();

        $this->assertDatabaseMissing('messages', ['id' => $message->id]);
    }

    public function test_deleting_a_user_deletes_documents_chunks_and_conversations(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();
        $chunk = DocumentChunk::factory()->for($document)->create();
        $conversation = Conversation::factory()->for($user)->create();
        $message = Message::factory()->for($conversation)->create();

        $user->delete();

        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        $this->assertDatabaseMissing('document_chunks', ['id' => $chunk->id]);
        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('messages', ['id' => $message->id]);
    }

    public function test_deleting_a_user_keeps_costs_purchases_invoices_and_logs_without_owner(): void
    {
        $user = User::factory()->create();
        $aiRequest = AiRequest::factory()->for($user)->create();
        $purchase = Purchase::factory()->for($user)->create();
        $invoice = Invoice::factory()->for($purchase)->create();
        $log = ActivityLog::factory()->for($user)->create();

        $user->delete();

        $this->assertNull($aiRequest->fresh()->user_id);
        $this->assertNull($purchase->fresh()->user_id);
        $this->assertNull($log->fresh()->user_id);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id]);
    }

    public function test_deleting_a_purchase_deletes_its_invoice(): void
    {
        $purchase = Purchase::factory()->create();
        $invoice = Invoice::factory()->for($purchase)->create();

        $purchase->delete();

        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
    }
}
