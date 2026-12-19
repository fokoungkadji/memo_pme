<?php

namespace Tests\Feature;

use Illuminate\Support\Env;
use Tests\TestCase;

class AiConfigTest extends TestCase
{
    public function test_the_llm_block_is_defined(): void
    {
        $this->assertIsArray(config('ai.llm'));
        $this->assertSame(['provider', 'url', 'key', 'model'], array_keys(config('ai.llm')));
    }

    public function test_the_embeddings_block_is_defined(): void
    {
        $this->assertIsArray(config('ai.embeddings'));
        $this->assertSame(['provider', 'url', 'key', 'model', 'dim'], array_keys(config('ai.embeddings')));
    }

    public function test_top_k_defaults_to_five(): void
    {
        $config = $this->loadAiConfigWith('RAG_TOP_K', null);

        $this->assertSame(5, $config['rag']['top_k']);
    }

    public function test_negative_numbers_are_rejected(): void
    {
        $this->assertSame(5, $this->loadAiConfigWith('RAG_TOP_K', '-1')['rag']['top_k']);
        $this->assertNull($this->loadAiConfigWith('EMBED_DIM', '-1')['embeddings']['dim']);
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
