<?php

namespace Tests\Feature;

use App\Enums\DocumentType;
use App\Enums\UserRole;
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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModelRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_user_gets_the_default_account_values(): void
    {
        $user = User::factory()->create()->refresh();

        $this->assertSame(UserRole::User, $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame(0, $user->credits_balance);
        $this->assertSame(10, $user->free_requests_left);
    }

    public function test_a_user_owns_documents(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();

        $this->assertTrue($user->documents->contains($document));
        $this->assertTrue($document->user->is($user));
        $this->assertSame(DocumentType::Txt, $document->type);
    }

    public function test_a_document_is_split_into_chunks_owned_by_the_same_user(): void
    {
        $document = Document::factory()->create();
        $chunk = DocumentChunk::factory()->for($document)->create();

        $this->assertTrue($document->chunks->contains($chunk));
        $this->assertTrue($chunk->document->is($document));
        $this->assertTrue($chunk->user->is($document->user));
    }

    public function test_a_chunk_created_through_its_document_gets_the_documents_owner(): void
    {
        $document = Document::factory()->create();

        $chunk = $document->chunks()->create([
            'position' => 0,
            'content' => 'Délai de préavis : trois mois.',
            'start_offset' => 0,
            'end_offset' => 30,
            'embedding_model' => 'fake-embed',
            'embedding' => array_fill(0, config('ai.embeddings.dim'), 0.5),
        ]);

        $this->assertSame($document->user_id, $chunk->user_id);
    }

    public function test_a_chunk_cannot_belong_to_another_user_than_its_documents_owner(): void
    {
        $document = Document::factory()->create();
        $stranger = User::factory()->create();

        $this->expectException(QueryException::class);

        DocumentChunk::factory()->for($document)->create(['user_id' => $stranger->id]);
    }

    public function test_a_conversation_holds_messages(): void
    {
        $user = User::factory()->create();
        $conversation = Conversation::factory()->for($user)->create();
        $message = Message::factory()->for($conversation)->create();

        $this->assertTrue($user->conversations->contains($conversation));
        $this->assertTrue($conversation->messages->contains($message));
        $this->assertTrue($message->conversation->is($conversation));
    }

    public function test_an_answer_lists_the_chunks_used_as_sources(): void
    {
        $chunk = DocumentChunk::factory()->create();
        $answer = Message::factory()->assistant()->create();

        $source = MessageSource::factory()->for($answer, 'message')->forChunk($chunk)->create(['score' => 0.87]);

        $this->assertTrue($answer->sources->first()->is($source));
        $this->assertTrue($source->chunk->is($chunk));
        $this->assertTrue($source->document->is($chunk->document));
        $this->assertEqualsWithDelta(0.87, $source->score, 0.0001);
        $this->assertTrue($chunk->answers->contains($answer));
    }

    public function test_a_user_has_ai_requests_purchases_and_activity_logs(): void
    {
        $user = User::factory()->create();
        $aiRequest = AiRequest::factory()->for($user)->create();
        $purchase = Purchase::factory()->for($user)->create();
        $log = ActivityLog::factory()->for($user)->create();

        $this->assertTrue($user->aiRequests->contains($aiRequest));
        $this->assertTrue($user->purchases->contains($purchase));
        $this->assertTrue($user->activityLogs->contains($log));
    }

    public function test_a_purchase_has_one_invoice(): void
    {
        $purchase = Purchase::factory()->create();
        $invoice = Invoice::factory()->for($purchase)->create();

        $this->assertTrue($purchase->invoice->is($invoice));
        $this->assertTrue($invoice->purchase->is($purchase));
    }

    public function test_a_user_can_create_an_api_token(): void
    {
        $user = User::factory()->create();

        $token = $user->createToken('test');

        $this->assertNotEmpty($token->plainTextToken);
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $user->id, 'name' => 'test']);
    }
}
