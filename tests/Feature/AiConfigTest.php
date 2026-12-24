<?php

namespace Tests\Feature;

use App\Services\Rag\TextChunker;
use Illuminate\Support\Env;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AiConfigTest extends TestCase
{
    public function test_the_llm_block_is_defined(): void
    {
        $this->assertIsArray(config('ai.llm'));
        $this->assertSame(
            ['provider', 'url', 'key', 'model', 'temperature', 'max_tokens', 'connect_timeout', 'timeout', 'keep_alive', 'retry'],
            array_keys(config('ai.llm')),
        );
    }

    public function test_the_embeddings_block_is_defined(): void
    {
        $this->assertIsArray(config('ai.embeddings'));
        $this->assertSame(
            ['provider', 'url', 'key', 'model', 'dim', 'connect_timeout', 'timeout', 'keep_alive', 'batch_size', 'document_prefix', 'query_prefix', 'retry'],
            array_keys(config('ai.embeddings')),
        );
    }

    public function test_the_retry_circuit_and_queue_blocks_have_their_defaults(): void
    {
        $this->assertSame(['max_attempts' => 2, 'base_delay_ms' => 500, 'max_delay_ms' => 2000], config('ai.llm.retry'));
        $this->assertSame(['max_attempts' => 3, 'base_delay_ms' => 300, 'max_delay_ms' => 2000], config('ai.embeddings.retry'));
        $this->assertSame(['failure_threshold' => 3, 'open_seconds' => 15], config('ai.circuit'));
        $this->assertSame(['max_waiting' => 2, 'max_wait_seconds' => 90, 'poll_ms' => 1000, 'stale_seconds' => 10], config('ai.queue'));
    }

    public function test_the_rag_block_is_defined(): void
    {
        $this->assertSame(
            ['top_k', 'chunk_characters', 'chunk_max_characters', 'chunk_overlap_characters', 'index_chunks_per_job', 'index_queue', 'index_job_timeout', 'index_pause'],
            array_keys(config('ai.rag')),
        );
    }

    public function test_the_indexing_settings_have_their_defaults(): void
    {
        $this->assertSame(4, config('ai.rag.index_chunks_per_job'));
        $this->assertSame('default', config('ai.rag.index_queue'));
        $this->assertSame(['enabled' => true, 'delay_seconds' => 10, 'max_seconds' => 600], config('ai.rag.index_pause'));
        $this->assertSame('search_document:', config('ai.embeddings.document_prefix'));
        $this->assertSame('search_query:', config('ai.embeddings.query_prefix'));
    }

    public function test_the_chunker_reads_its_sizes_from_the_configuration(): void
    {
        config([
            'ai.rag.chunk_characters' => 300,
            'ai.rag.chunk_max_characters' => 450,
            'ai.rag.chunk_overlap_characters' => 30,
        ]);

        $chunker = $this->app->make(TextChunker::class);

        $this->assertSame([300, 450, 30], [$chunker->targetCharacters, $chunker->maxCharacters, $chunker->overlapCharacters]);
    }

    /**
     * Valeurs décidées à la tâche 18.1 (scripts/llm-bench/RAPPORT.md).
     *
     * @return array<string, array{string, string, int|float|null}>
     */
    public static function defaults(): array
    {
        return [
            '4 extraits' => ['RAG_TOP_K', 'rag.top_k', 4],
            'extraits de 500 caractères' => ['RAG_CHUNK_CHARACTERS', 'rag.chunk_characters', 500],
            'maximum strict de 1000 caractères' => ['RAG_CHUNK_MAX_CHARACTERS', 'rag.chunk_max_characters', 1000],
            'chevauchement de 80 caractères' => ['RAG_CHUNK_OVERLAP', 'rag.chunk_overlap_characters', 80],
            'réponse de 300 tokens' => ['LLM_MAX_TOKENS', 'llm.max_tokens', 300],
            'température basse' => ['LLM_TEMPERATURE', 'llm.temperature', 0.2],
            'connexion au LLM' => ['LLM_CONNECT_TIMEOUT', 'llm.connect_timeout', 10],
            'réponse du LLM avant les 180 s du navigateur' => ['LLM_TIMEOUT', 'llm.timeout', 150],
            'keep_alive du LLM laissé au serveur' => ['LLM_KEEP_ALIVE', 'llm.keep_alive', null],
            'connexion aux embeddings' => ['EMBED_CONNECT_TIMEOUT', 'embeddings.connect_timeout', 10],
            'réponse des embeddings' => ['EMBED_TIMEOUT', 'embeddings.timeout', 60],
            'keep_alive des embeddings laissé au serveur' => ['EMBED_KEEP_ALIVE', 'embeddings.keep_alive', null],
            'lots de 16 textes' => ['EMBED_BATCH_SIZE', 'embeddings.batch_size', 16],
        ];
    }

    #[DataProvider('defaults')]
    public function test_a_missing_variable_gives_the_default_value(string $variable, string $key, int|float|null $expected): void
    {
        $this->assertSame($expected, data_get($this->loadAiConfigWith($variable, null), $key));
    }

    /**
     * @return array<string, array{string, string, string, int|float|string|null}>
     */
    public static function overrides(): array
    {
        return [
            'nombre de tokens' => ['LLM_MAX_TOKENS', 'llm.max_tokens', '500', 500],
            'température' => ['LLM_TEMPERATURE', 'llm.temperature', '0.7', 0.7],
            'température nulle' => ['LLM_TEMPERATURE', 'llm.temperature', '0', 0.0],
            'keep_alive' => ['LLM_KEEP_ALIVE', 'llm.keep_alive', '10m', '10m'],
            'keep_alive zéro (décharger aussitôt)' => ['EMBED_KEEP_ALIVE', 'embeddings.keep_alive', '0', '0'],
            'keep_alive vide' => ['LLM_KEEP_ALIVE', 'llm.keep_alive', '', null],
            'taille des lots' => ['EMBED_BATCH_SIZE', 'embeddings.batch_size', '32', 32],
            'maximum suivant la taille visée' => ['RAG_CHUNK_CHARACTERS', 'rag.chunk_max_characters', '300', 600],
            'chevauchement' => ['RAG_CHUNK_OVERLAP', 'rag.chunk_overlap_characters', '40', 40],
            'chevauchement désactivé' => ['RAG_CHUNK_OVERLAP', 'rag.chunk_overlap_characters', '0', 0],
        ];
    }

    #[DataProvider('overrides')]
    public function test_a_variable_replaces_the_default_value(string $variable, string $key, string $value, int|float|string|null $expected): void
    {
        $this->assertSame($expected, data_get($this->loadAiConfigWith($variable, $value), $key));
    }

    /**
     * @return array<string, array{string, string, string, int|float|null}>
     */
    public static function invalidValues(): array
    {
        return [
            'top_k négatif' => ['RAG_TOP_K', 'rag.top_k', '-1', 4],
            'dimension négative' => ['EMBED_DIM', 'embeddings.dim', '-1', null],
            'tokens négatifs' => ['LLM_MAX_TOKENS', 'llm.max_tokens', '-5', 300],
            'délai nul' => ['LLM_TIMEOUT', 'llm.timeout', '0', 150],
            'température négative' => ['LLM_TEMPERATURE', 'llm.temperature', '-0.5', 0.2],
            'température trop haute' => ['LLM_TEMPERATURE', 'llm.temperature', '3', 0.2],
            'température illisible' => ['LLM_TEMPERATURE', 'llm.temperature', 'basse', 0.2],
            'chevauchement négatif' => ['RAG_CHUNK_OVERLAP', 'rag.chunk_overlap_characters', '-3', 80],
            'chevauchement illisible' => ['RAG_CHUNK_OVERLAP', 'rag.chunk_overlap_characters', 'petit', 80],
            'taille de lot illisible' => ['EMBED_BATCH_SIZE', 'embeddings.batch_size', 'beaucoup', 16],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_an_invalid_value_gives_the_default_value(string $variable, string $key, string $value, int|float|null $expected): void
    {
        $this->assertSame($expected, data_get($this->loadAiConfigWith($variable, $value), $key));
    }

    public function test_the_test_suite_never_uses_a_real_provider(): void
    {
        $this->assertSame('fake', config('ai.llm.provider'));
        $this->assertSame('fake', config('ai.embeddings.provider'));
    }

    /**
     * Reload config/ai.php with a variable replaced or removed (null), whatever the local .env says.
     *
     * @return array<string, mixed>
     */
    private function loadAiConfigWith(string $variable, ?string $value): array
    {
        $repository = Env::getRepository();
        $previousValue = $repository->get($variable);
        $previousEnv = $_ENV[$variable] ?? null;
        $previousServer = $_SERVER[$variable] ?? null;

        unset($_ENV[$variable], $_SERVER[$variable]);
        putenv($variable);

        if ($value !== null) {
            $_SERVER[$variable] = $_ENV[$variable] = $value;
        }

        try {
            return require config_path('ai.php');
        } finally {
            unset($_ENV[$variable], $_SERVER[$variable]);

            if ($previousEnv !== null) {
                $_ENV[$variable] = $previousEnv;
            }
            if ($previousServer !== null) {
                $_SERVER[$variable] = $previousServer;
            }
            if ($previousValue !== null) {
                putenv("{$variable}={$previousValue}");
            }
        }
    }
}
