<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentChunk;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VectorColumnTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_embedding_keeps_the_configured_number_of_dimensions(): void
    {
        $dimensions = config('ai.embeddings.dim');
        $chunk = DocumentChunk::factory()->create();

        $this->assertIsInt($dimensions);
        $this->assertCount($dimensions, $chunk->fresh()->embedding);
    }

    public function test_an_embedding_with_the_wrong_number_of_dimensions_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        DocumentChunk::factory()->create(['embedding' => [0.1, 0.2, 0.3]]);
    }

    public function test_the_embedding_column_has_a_vector_index(): void
    {
        $index = DB::selectOne(
            'SELECT INDEX_TYPE AS index_type FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['document_chunks', 'embedding'],
        );

        $this->assertSame('VECTOR', $index->index_type);
    }

    public function test_the_chunk_text_has_a_fulltext_index_for_the_keyword_search(): void
    {
        $index = DB::selectOne(
            'SELECT INDEX_NAME AS index_name, INDEX_TYPE AS index_type FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['document_chunks', 'content'],
        );

        $this->assertSame(['document_chunks_content_fulltext', 'FULLTEXT'], [$index->index_name, $index->index_type]);
    }

    public function test_the_nearest_chunk_of_a_user_is_found_among_their_own_chunks_only(): void
    {
        $dimensions = config('ai.embeddings.dim');
        $document = Document::factory()->create();
        $near = DocumentChunk::factory()->for($document)->create(['embedding' => array_fill(0, $dimensions, 0.9)]);
        DocumentChunk::factory()->for($document)->create(['embedding' => array_merge(array_fill(0, $dimensions - 1, 0.1), [-1.0])]);
        DocumentChunk::factory()->create(['embedding' => array_fill(0, $dimensions, 1.0)]);

        $question = json_encode(array_fill(0, $dimensions, 1.0));
        $nearest = DB::selectOne(
            'SELECT id FROM document_chunks WHERE user_id = ?
             ORDER BY VEC_DISTANCE_COSINE(embedding, VEC_FromText(?)) LIMIT 1',
            [$document->user_id, $question],
        );

        $this->assertSame($near->id, $nearest->id);
    }
}
