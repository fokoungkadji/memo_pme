<?php

namespace Tests\Feature\Ai;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiConfigurationException;
use App\Ai\VectorColumnDimension;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VectorColumnDimensionTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reads_the_size_of_the_vector_column(): void
    {
        $this->assertSame(768, app(VectorColumnDimension::class)->current());
    }

    public function test_the_configured_dimension_matches_the_column(): void
    {
        app(VectorColumnDimension::class)->assertMatches(768);

        $this->addToAssertionCount(1);
    }

    public function test_a_different_dimension_is_refused_with_a_clear_message(): void
    {
        $this->expectExceptionObject(new AiConfigurationException(
            'EMBED_DIM=384 mais la colonne VECTOR de document_chunks fait 768 dimensions : '
            .'remettre EMBED_DIM=768, ou modifier la colonne par une migration et recalculer les embeddings.',
        ));

        app(VectorColumnDimension::class)->assertMatches(384);
    }

    public function test_the_embedding_generator_checks_the_column_on_first_use(): void
    {
        Config::set('ai.embeddings.dim', 1024);

        $this->expectException(AiConfigurationException::class);
        $this->expectExceptionMessage('EMBED_DIM=1024');

        app(EmbeddingGenerator::class);
    }

    public function test_the_column_is_read_only_once_per_process(): void
    {
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (str_contains($query->sql, 'information_schema.COLUMNS')) {
                $queries++;
            }
        });

        app(VectorColumnDimension::class)->assertMatches(768);
        app(VectorColumnDimension::class)->assertMatches(768);
        app()->forgetScopedInstances();
        app(EmbeddingGenerator::class);

        $this->assertSame(1, $queries);
    }
}
