<?php

namespace Tests\Feature\Rag\Answering;

use App\Models\AiRequest;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\MessageSource;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\ChecksSchemaIsRestored;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

/**
 * Les trois migrations de la tâche 20.4 doivent s'annuler puis se rejouer sans erreur, même avec des
 * lignes déjà écrites. La base est validée pour de vrai (une modification de structure ne se défait
 * pas avec une transaction de test) : DatabaseTruncation, comme InvoiceMigrationTest.
 */
class AnswerRecordingMigrationTest extends TestCase
{
    use ChecksSchemaIsRestored;
    use DatabaseTruncation, TruncatesTablesAfterEach;

    private const MIGRATIONS = [
        'database/migrations/2026_12_25_120000_add_not_found_status_to_messages_table.php',
        'database/migrations/2026_12_25_073443_add_tracking_to_ai_requests_table.php',
        'database/migrations/2026_12_25_073442_rebuild_message_sources_table_for_citations.php',
        'database/migrations/2026_12_25_073441_add_answer_fields_to_messages_table.php',
    ];

    /**
     * La tâche 22.5 retire `ai_requests.estimated_cost`, que `add_tracking_to_ai_requests_table` modifie en
     * le rendant facultatif : pour annuler celle-ci, la suppression est annulée d'abord (colonne recréée).
     */
    private const DROP_ESTIMATED_COST = 'database/migrations/2026_12_29_160000_drop_estimated_cost_from_ai_requests_table.php';

    /**
     * Remet la base à jour même si le test a échoué en route ; TruncatesTablesAfterEach la vide ensuite.
     */
    protected function tearDown(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        parent::tearDown();
    }

    public function test_the_migrations_roll_back_and_replay_with_rows_already_written(): void
    {
        $chunk = DocumentChunk::factory()->create();
        $answer = Message::factory()->assistant()->create();
        MessageSource::factory()->for($answer, 'message')->forChunk($chunk)->create(['citation_number' => 1, 'score' => 0.25]);
        MessageSource::factory()->for($answer, 'message')->create(['citation_number' => 2]);
        $aiRequest = AiRequest::factory()->create();
        DB::table('ai_requests')->where('id', $aiRequest->id)->update(['input_tokens' => null, 'output_tokens' => null, 'estimated_cost_micros' => null]);

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => [self::DROP_ESTIMATED_COST, ...self::MIGRATIONS], '--step' => 1000, '--force' => true]));

        $this->assertFalse(Schema::hasColumn('messages', 'status'));
        $this->assertFalse(Schema::hasColumn('messages', 'credit_reservation_id'));
        $this->assertSame(['message_id', 'document_chunk_id', 'score'], Schema::getColumnListing('message_sources'));
        $this->assertFalse(Schema::hasColumn('ai_requests', 'message_id'));
        $this->assertFalse(Schema::hasColumn('ai_requests', 'duration_ms'));
        $this->assertSame(
            [['message_id' => $answer->id, 'document_chunk_id' => $chunk->id]],
            DB::table('message_sources')->get(['message_id', 'document_chunk_id'])->map(fn (object $row): array => (array) $row)->all(),
            'Seule la source dont le morceau existe tient dans l’ancien format.',
        );
        $this->assertSame(0, (int) DB::table('ai_requests')->where('id', $aiRequest->id)->value('input_tokens'));

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertTrue(Schema::hasColumn('messages', 'status'));
        $this->assertTrue(Schema::hasColumn('message_sources', 'citation_number'));
        $this->assertTrue(Schema::hasColumn('ai_requests', 'first_token_ms'));
        $this->assertSame(0, DB::table('message_sources')->count());
        $this->assertDatabaseHas('messages', ['id' => $answer->id]);
        $this->assertDatabaseHas('ai_requests', ['id' => $aiRequest->id]);
    }

    public function test_the_not_found_status_migration_rolls_back_to_completed_and_replays(): void
    {
        $notFound = Message::factory()->assistant()->create();
        DB::table('messages')->where('id', $notFound->id)->update(['status' => 'not_found']);
        $stopped = Message::factory()->assistant()->create();
        DB::table('messages')->where('id', $stopped->id)->update(['status' => 'stopped']);

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => [self::MIGRATIONS[0]], '--force' => true]));

        $this->assertSame('completed', DB::table('messages')->where('id', $notFound->id)->value('status'), 'Le texte reste lisible dans l’ancien format.');
        $this->assertSame('stopped', DB::table('messages')->where('id', $stopped->id)->value('status'));
        $this->assertSame(
            "enum('completed','interrupted','failed','stopped')",
            collect(DB::select("SHOW COLUMNS FROM messages LIKE 'status'"))->first()->Type,
        );

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        DB::table('messages')->where('id', $notFound->id)->update(['status' => 'not_found']);
        $this->assertSame('not_found', DB::table('messages')->where('id', $notFound->id)->value('status'));
        $column = collect(DB::select("SHOW COLUMNS FROM messages LIKE 'status'"))->first();
        $this->assertSame('YES', $column->Null, 'La colonne reste facultative.');
        $this->assertSame(['id', 'conversation_id', 'role', 'content', 'status'], array_slice(Schema::getColumnListing('messages'), 0, 5), 'La colonne reste après content.');
    }

    public function test_the_tokens_and_the_cost_of_a_request_can_be_empty(): void
    {
        $aiRequest = AiRequest::factory()->create();

        DB::table('ai_requests')->where('id', $aiRequest->id)->update(['input_tokens' => null, 'output_tokens' => null, 'estimated_cost_micros' => null]);

        $fresh = $aiRequest->fresh();
        $this->assertNull($fresh?->input_tokens);
        $this->assertNull($fresh?->estimated_cost_micros);
    }
}
