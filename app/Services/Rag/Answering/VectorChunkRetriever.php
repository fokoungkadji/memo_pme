<?php

namespace App\Services\Rag\Answering;

use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\VectorSearch;
use Illuminate\Container\Attributes\Config;

/**
 * Recherche vectorielle exacte dans les documents de l'utilisateur (VectorSearch, tâche 19.3),
 * `ai.rag.top_k` morceaux. Remplacée par la recherche hybride à la tâche 20.2.
 */
class VectorChunkRetriever implements ChunkRetriever
{
    public function __construct(
        private readonly VectorSearch $search,
        #[Config('ai.rag.top_k')]
        private readonly int $topK = 4,
    ) {}

    public function retrieve(AnswerContext $context): array
    {
        return $this->search->search($context->user, $context->queryVector, $this->topK);
    }
}
