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
            ['provider', 'url', 'key', 'model', 'temperature', 'max_tokens', 'context_tokens', 'connect_timeout', 'timeout', 'keep_alive', 'retry'],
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
        $this->assertSame(['max_waiting' => 2, 'max_wait_seconds' => 90, 'poll_ms' => 1000, 'stale_seconds' => 10, 'streaming_stale_seconds' => 60], config('ai.queue'));
    }

    public function test_the_rag_block_is_defined(): void
    {
        $this->assertSame(
            ['top_k', 'chunk_characters', 'chunk_max_characters', 'chunk_overlap_characters', 'index_chunks_per_job', 'index_queue', 'index_job_timeout', 'index_pause', 'hybrid', 'synonyms'],
            array_keys(config('ai.rag')),
        );
    }

    public function test_synonyms_are_on_by_default(): void
    {
        $this->assertSame(['enabled' => true, 'weight' => 1.0], config('ai.rag.synonyms'));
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
            'contexte de 4096 tokens' => ['LLM_CONTEXT_TOKENS', 'llm.context_tokens', 4096],
            'température basse' => ['LLM_TEMPERATURE', 'llm.temperature', 0.2],
            'connexion au LLM' => ['LLM_CONNECT_TIMEOUT', 'llm.connect_timeout', 10],
            'réponse du LLM avant les 180 s du navigateur' => ['LLM_TIMEOUT', 'llm.timeout', 150],
            'keep_alive du LLM laissé au serveur' => ['LLM_KEEP_ALIVE', 'llm.keep_alive', null],
            'connexion aux embeddings' => ['EMBED_CONNECT_TIMEOUT', 'embeddings.connect_timeout', 10],
            'réponse des embeddings' => ['EMBED_TIMEOUT', 'embeddings.timeout', 60],
            'keep_alive des embeddings laissé au serveur' => ['EMBED_KEEP_ALIVE', 'embeddings.keep_alive', null],
            'lots de 16 textes' => ['EMBED_BATCH_SIZE', 'embeddings.batch_size', 16],
            'deux appels au plus pour la génération' => ['LLM_RETRY_MAX_ATTEMPTS', 'llm.retry.max_attempts', 2],
            'attente de base de la génération' => ['LLM_RETRY_BASE_DELAY_MS', 'llm.retry.base_delay_ms', 500],
            'attente maximale de la génération' => ['LLM_RETRY_MAX_DELAY_MS', 'llm.retry.max_delay_ms', 2000],
            'trois appels au plus pour les embeddings' => ['EMBED_RETRY_MAX_ATTEMPTS', 'embeddings.retry.max_attempts', 3],
            'attente de base des embeddings' => ['EMBED_RETRY_BASE_DELAY_MS', 'embeddings.retry.base_delay_ms', 300],
            'attente maximale des embeddings' => ['EMBED_RETRY_MAX_DELAY_MS', 'embeddings.retry.max_delay_ms', 2000],
            'disjoncteur après 3 pannes' => ['AI_CIRCUIT_FAILURES', 'circuit.failure_threshold', 3],
            'disjoncteur ouvert 15 s' => ['AI_CIRCUIT_OPEN_SECONDS', 'circuit.open_seconds', 15],
            '2 questions en attente' => ['AI_QUEUE_MAX_WAITING', 'queue.max_waiting', 2],
            'attente de 90 s au plus' => ['AI_QUEUE_MAX_WAIT_SECONDS', 'queue.max_wait_seconds', 90],
            'questions de 2000 caractères au plus' => ['AI_QUESTION_MAX_CHARACTERS', 'questions.max_characters', 2000],
            '5 questions par minute' => ['AI_QUESTIONS_PER_MINUTE', 'questions.per_minute', 5],
            '4 morceaux par lot d’indexation' => ['RAG_INDEX_CHUNKS_PER_JOB', 'rag.index_chunks_per_job', 4],
            'pause revérifiée toutes les 10 s' => ['RAG_INDEX_PAUSE_DELAY_SECONDS', 'rag.index_pause.delay_seconds', 10],
            'pause de 600 s au plus' => ['RAG_INDEX_PAUSE_MAX_SECONDS', 'rag.index_pause.max_seconds', 600],
            '10 candidats par recherche' => ['RAG_HYBRID_CANDIDATES', 'rag.hybrid.candidates', 10],
            'constante RRF de 60' => ['RAG_RRF_K', 'rag.hybrid.rrf_k', 60],
            'poids du sens' => ['RAG_HYBRID_VECTOR_WEIGHT', 'rag.hybrid.vector_weight', 1.0],
            'poids des mots-clés' => ['RAG_HYBRID_KEYWORD_WEIGHT', 'rag.hybrid.keyword_weight', 1.0],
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
            'délai à la borne haute' => ['LLM_TIMEOUT', 'llm.timeout', '170', 170],
            'appels de la génération' => ['LLM_RETRY_MAX_ATTEMPTS', 'llm.retry.max_attempts', '1', 1],
            'attente de base des embeddings' => ['EMBED_RETRY_BASE_DELAY_MS', 'embeddings.retry.base_delay_ms', '100', 100],
            'seuil du disjoncteur' => ['AI_CIRCUIT_FAILURES', 'circuit.failure_threshold', '5', 5],
            'durée du disjoncteur' => ['AI_CIRCUIT_OPEN_SECONDS', 'circuit.open_seconds', '30', 30],
            'place dans la file' => ['AI_QUEUE_MAX_WAITING', 'queue.max_waiting', '3', 3],
            'attente dans la file' => ['AI_QUEUE_MAX_WAIT_SECONDS', 'queue.max_wait_seconds', '60', 60],
            'longueur des questions' => ['AI_QUESTION_MAX_CHARACTERS', 'questions.max_characters', '500', 500],
            'questions par minute' => ['AI_QUESTIONS_PER_MINUTE', 'questions.per_minute', '10', 10],
            'morceaux par lot' => ['RAG_INDEX_CHUNKS_PER_JOB', 'rag.index_chunks_per_job', '8', 8],
            'file d’indexation' => ['RAG_INDEX_QUEUE', 'rag.index_queue', 'indexing', 'indexing'],
            'file d’indexation vide' => ['RAG_INDEX_QUEUE', 'rag.index_queue', '', 'default'],
            'pause revérifiée à la borne haute' => ['RAG_INDEX_PAUSE_DELAY_SECONDS', 'rag.index_pause.delay_seconds', '120', 120],
            'pause maximale à la borne haute' => ['RAG_INDEX_PAUSE_MAX_SECONDS', 'rag.index_pause.max_seconds', '1800', 1800],
            'candidats à la borne haute' => ['RAG_HYBRID_CANDIDATES', 'rag.hybrid.candidates', '50', 50],
            'constante RRF' => ['RAG_RRF_K', 'rag.hybrid.rrf_k', '20', 20],
            'mots-clés coupés' => ['RAG_HYBRID_KEYWORD_WEIGHT', 'rag.hybrid.keyword_weight', '0', 0.0],
            'poids décimal du sens' => ['RAG_HYBRID_VECTOR_WEIGHT', 'rag.hybrid.vector_weight', '1.5', 1.5],
            'préfixe des morceaux' => ['EMBED_DOCUMENT_PREFIX', 'embeddings.document_prefix', 'passage: ', 'passage:'],
            'préfixe des morceaux vide' => ['EMBED_DOCUMENT_PREFIX', 'embeddings.document_prefix', '', ''],
            'préfixe des morceaux fait d’espaces' => ['EMBED_DOCUMENT_PREFIX', 'embeddings.document_prefix', '   ', ''],
            'préfixe des questions' => ['EMBED_QUERY_PREFIX', 'embeddings.query_prefix', 'query:', 'query:'],
            'préfixe des questions vide' => ['EMBED_QUERY_PREFIX', 'embeddings.query_prefix', '', ''],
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
            'tokens suivis de lettres' => ['LLM_MAX_TOKENS', 'llm.max_tokens', '12abc', 300],
            'tokens décimaux' => ['LLM_MAX_TOKENS', 'llm.max_tokens', '10.9', 300],
            'tokens en notation scientifique' => ['LLM_MAX_TOKENS', 'llm.max_tokens', '1e3', 300],
            'tokens au-delà du contexte' => ['LLM_MAX_TOKENS', 'llm.max_tokens', '99999999', 300],
            'contexte trop petit' => ['LLM_CONTEXT_TOKENS', 'llm.context_tokens', '100', 4096],
            'contexte démesuré' => ['LLM_CONTEXT_TOKENS', 'llm.context_tokens', '9999999', 4096],
            'délai au-delà des 180 s du navigateur' => ['LLM_TIMEOUT', 'llm.timeout', '171', 150],
            'délai de connexion trop long' => ['LLM_CONNECT_TIMEOUT', 'llm.connect_timeout', '600', 10],
            'délai des embeddings trop long' => ['EMBED_TIMEOUT', 'embeddings.timeout', '100000', 60],
            'trop de nouvelles tentatives' => ['LLM_RETRY_MAX_ATTEMPTS', 'llm.retry.max_attempts', '50', 2],
            'aucun appel' => ['EMBED_RETRY_MAX_ATTEMPTS', 'embeddings.retry.max_attempts', '0', 3],
            'attente de base trop longue' => ['LLM_RETRY_BASE_DELAY_MS', 'llm.retry.base_delay_ms', '999999', 500],
            'attente maximale trop longue' => ['EMBED_RETRY_MAX_DELAY_MS', 'embeddings.retry.max_delay_ms', '999999', 2000],
            'lots démesurés' => ['EMBED_BATCH_SIZE', 'embeddings.batch_size', '100000', 16],
            'dimension suivie de lettres' => ['EMBED_DIM', 'embeddings.dim', '768abc', null],
            'dimension au-delà du type VECTOR' => ['EMBED_DIM', 'embeddings.dim', '16384', null],
            'disjoncteur illisible' => ['AI_CIRCUIT_FAILURES', 'circuit.failure_threshold', 'trois', 3],
            'disjoncteur ouvert trop longtemps' => ['AI_CIRCUIT_OPEN_SECONDS', 'circuit.open_seconds', '3600', 15],
            'file démesurée' => ['AI_QUEUE_MAX_WAITING', 'queue.max_waiting', '50', 2],
            'attente dans la file trop longue' => ['AI_QUEUE_MAX_WAIT_SECONDS', 'queue.max_wait_seconds', '600', 90],
            'question démesurée' => ['AI_QUESTION_MAX_CHARACTERS', 'questions.max_characters', '50000', 2000],
            'questions par minute illisibles' => ['AI_QUESTIONS_PER_MINUTE', 'questions.per_minute', 'cinq', 5],
            'trop de candidats' => ['RAG_HYBRID_CANDIDATES', 'rag.hybrid.candidates', '51', 10],
            'constante RRF nulle' => ['RAG_RRF_K', 'rag.hybrid.rrf_k', '0', 60],
            'poids négatif' => ['RAG_HYBRID_KEYWORD_WEIGHT', 'rag.hybrid.keyword_weight', '-1', 1.0],
            'poids illisible' => ['RAG_HYBRID_VECTOR_WEIGHT', 'rag.hybrid.vector_weight', 'fort', 1.0],
            'trop d’extraits' => ['RAG_TOP_K', 'rag.top_k', '1000', 4],
            'morceaux démesurés' => ['RAG_CHUNK_CHARACTERS', 'rag.chunk_characters', '100000', 500],
            'maximum démesuré' => ['RAG_CHUNK_MAX_CHARACTERS', 'rag.chunk_max_characters', '100000', 1000],
            'chevauchement démesuré' => ['RAG_CHUNK_OVERLAP', 'rag.chunk_overlap_characters', '99999', 80],
            'lot d’indexation au-delà du délai de 55 s' => ['RAG_INDEX_CHUNKS_PER_JOB', 'rag.index_chunks_per_job', '500', 4],
            'pause revérifiée trop tard' => ['RAG_INDEX_PAUSE_DELAY_SECONDS', 'rag.index_pause.delay_seconds', '500', 10],
            'pause maximale trop longue' => ['RAG_INDEX_PAUSE_MAX_SECONDS', 'rag.index_pause.max_seconds', '99999', 600],
        ];
    }

    #[DataProvider('invalidValues')]
    public function test_an_invalid_value_gives_the_default_value(string $variable, string $key, string $value, int|float|null $expected): void
    {
        $this->assertSame($expected, data_get($this->loadAiConfigWith($variable, $value), $key));
    }

    public function test_the_index_pause_switch_reads_the_usual_words(): void
    {
        $this->assertFalse(data_get($this->loadAiConfigWith('RAG_INDEX_PAUSE', 'false'), 'rag.index_pause.enabled'));
        $this->assertFalse(data_get($this->loadAiConfigWith('RAG_INDEX_PAUSE', 'off'), 'rag.index_pause.enabled'));
        $this->assertTrue(data_get($this->loadAiConfigWith('RAG_INDEX_PAUSE', ''), 'rag.index_pause.enabled'));
        $this->assertTrue(data_get($this->loadAiConfigWith('RAG_INDEX_PAUSE', null), 'rag.index_pause.enabled'));

        $config = $this->loadAiConfigWith('RAG_INDEX_PAUSE', 'peut-être');
        $this->assertTrue(data_get($config, 'rag.index_pause.enabled'));
        $this->assertContains(['variable' => 'RAG_INDEX_PAUSE', 'used' => 'true', 'expected' => 'true ou false'], $config['ignored_variables']);
    }

    public function test_an_ignored_variable_is_listed_with_the_value_really_used(): void
    {
        $config = $this->loadAiConfigWith('LLM_TIMEOUT', '100000');

        $this->assertContains(['variable' => 'LLM_TIMEOUT', 'used' => '150', 'expected' => 'un entier de 1 à 170'], $config['ignored_variables']);
    }

    public function test_absent_or_valid_variables_are_not_listed_as_ignored(): void
    {
        $this->assertNotContains('LLM_TIMEOUT', array_column($this->loadAiConfigWith('LLM_TIMEOUT', null)['ignored_variables'], 'variable'));
        $this->assertNotContains('LLM_TIMEOUT', array_column($this->loadAiConfigWith('LLM_TIMEOUT', '')['ignored_variables'], 'variable'));
        $this->assertNotContains('LLM_TIMEOUT', array_column($this->loadAiConfigWith('LLM_TIMEOUT', '120')['ignored_variables'], 'variable'));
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
