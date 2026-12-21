<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AiRequest;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CascadeDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_document_deletes_its_chunks_and_their_source_links(): void
    {
        $document = Document::factory()->create();
        $chunk = DocumentChunk::factory()->for($document)->create();
        $answer = Message::factory()->assistant()->create();
        $answer->sources()->attach($chunk, ['score' => 0.5]);

        $document->delete();

        $this->assertDatabaseMissing('document_chunks', ['id' => $chunk->id]);
        $this->assertDatabaseCount('message_sources', 0);
        $this->assertDatabaseHas('messages', ['id' => $answer->id]);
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
