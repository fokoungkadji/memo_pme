<?php

namespace App\Services\Rag\Answering\Contracts;

use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\ChunkMatch;

/**
 * Recherche des morceaux utiles à une question, dans les documents de `$context->user`
 * seulement. Aujourd'hui : recherche vectorielle (VectorChunkRetriever) ; tâche 20.2 :
 * recherche hybride (mots-clés + sens), qui lira aussi `$context->question`.
 */
interface ChunkRetriever
{
    /**
     * @return list<ChunkMatch> du plus utile au moins utile
     */
    public function retrieve(AnswerContext $context): array;
}
