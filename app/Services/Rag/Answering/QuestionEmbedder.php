<?php

namespace App\Services\Rag\Answering;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiProviderException;
use Illuminate\Container\Attributes\Config;

/**
 * Embedding de la question, avec le préfixe de requête du modèle (« search_query: » pour
 * nomic-embed-text, docs/ai.md § 10), écrit comme celui des morceaux (ChunkEmbeddingText) :
 * préfixe, espace, texte. Les erreurs de l'IA (docs/ai.md § 4) remontent telles quelles.
 */
class QuestionEmbedder
{
    public function __construct(
        private readonly EmbeddingGenerator $embeddings,
        #[Config('ai.embeddings.query_prefix')]
        private readonly string $prefix = '',
    ) {}

    /**
     * @return list<float>
     *
     * @throws AiProviderException
     */
    public function embed(string $question): array
    {
        $text = $this->prefix === '' ? $question : $this->prefix.' '.$question;

        return $this->embeddings->embed($text)->first();
    }
}
