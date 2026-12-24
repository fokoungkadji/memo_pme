<?php

namespace Tests\Feature\Rag;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Base des tests d'indexation : faux modèle d'embeddings (jamais de vraie IA),
 * petits lots, et un document à texte connu.
 */
abstract class IndexingTestCase extends TestCase
{
    use RefreshDatabase;

    protected FakeEmbeddingGenerator $embeddings;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.rag.index_chunks_per_job' => 2]);
        $this->embeddings = new FakeEmbeddingGenerator((int) config('ai.embeddings.dim'));
        $this->app->instance(EmbeddingGenerator::class, $this->embeddings);
    }

    /**
     * Texte d'environ 3 000 caractères : plusieurs morceaux de 500 caractères visés.
     */
    protected function longText(): string
    {
        $paragraphs = [];

        foreach (range(1, 6) as $number) {
            $paragraphs[] = 'ARTICLE '.$number.' : OBLIGATIONS'."\n\n".str_repeat("Le prestataire s'engage à intervenir sous quarante-huit heures ouvrées (point {$number}). ", 6);
        }

        return implode("\n\n", $paragraphs);
    }

    protected function documentWithText(?string $text = null, ?User $user = null): Document
    {
        return Document::factory()->for($user ?? User::factory()->create())->create([
            'extracted_text' => $text ?? $this->longText(),
        ]);
    }
}
