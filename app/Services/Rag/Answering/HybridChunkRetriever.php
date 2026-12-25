<?php

namespace App\Services\Rag\Answering;

use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\ChunkMatch;
use App\Services\Rag\KeywordSearch;
use App\Services\Rag\ReciprocalRankFusion;
use App\Services\Rag\VectorSearch;
use Illuminate\Container\Attributes\Config;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * Recherche hybride (tâche 20.2) : `candidates` morceaux par le sens (VectorSearch) et autant
 * par les mots-clés (KeywordSearch), fusionnés par rang réciproque (RRF), sans doublon, puis les
 * `top_k` premiers. Les deux recherches filtrent par utilisateur dans leur propre requête.
 *
 * La recherche par mots-clés est un complément : sans mot-clé utilisable, avec un poids à 0 ou
 * en cas d'erreur SQL (journalisée sans la question ni le SQL), seule la recherche par le sens
 * compte, sans erreur pour l'utilisateur. Une erreur de la recherche par le sens, elle, remonte.
 * Mesures : scripts/rag-eval/RAPPORT.md, docs/ai.md (recherche hybride).
 */
class HybridChunkRetriever implements ChunkRetriever
{
    public function __construct(
        private readonly VectorSearch $vectorSearch,
        private readonly KeywordSearch $keywordSearch,
        #[Config('ai.rag.top_k')]
        private readonly int $topK = 4,
        #[Config('ai.rag.hybrid.candidates')]
        private readonly int $candidates = 10,
        #[Config('ai.rag.hybrid.rrf_k')]
        private readonly int $rrfK = 60,
        #[Config('ai.rag.hybrid.vector_weight')]
        private readonly float $vectorWeight = 1.0,
        #[Config('ai.rag.hybrid.keyword_weight')]
        private readonly float $keywordWeight = 1.0,
        #[Config('ai.rag.synonyms.enabled')]
        private readonly bool $synonyms = true,
        #[Config('ai.rag.synonyms.weight')]
        private readonly float $synonymWeight = 1.0,
    ) {}

    public function retrieve(AnswerContext $context): array
    {
        $candidates = max($this->candidates, $this->topK);
        $bySense = $this->vectorSearch->search($context->user, $context->queryVector, $candidates);
        $byKeywords = $this->keywordMatches($context, $candidates, $this->keywordWeight, 'search');
        $bySynonyms = $this->synonyms ? $this->keywordMatches($context, $candidates, $this->synonymWeight, 'searchSynonyms') : [];

        if ($byKeywords === [] && $bySynonyms === []) {
            return array_slice($bySense, 0, $this->topK);
        }

        return (new ReciprocalRankFusion($this->rrfK))->fuse(
            [$bySense, $byKeywords, $bySynonyms],
            [$this->vectorWeight, $this->keywordWeight, $this->synonymWeight],
            $this->topK,
        );
    }

    /**
     * Recherche par mots-clés de la question (« search ») ou par leurs seuls synonymes
     * (« searchSynonyms », tâche 20.6) ; un poids à 0 la saute.
     *
     * @return list<ChunkMatch>
     */
    private function keywordMatches(AnswerContext $context, int $candidates, float $weight, string $method): array
    {
        if ($weight <= 0.0) {
            return [];
        }

        try {
            return $method === 'searchSynonyms'
                ? $this->keywordSearch->searchSynonyms($context->user, $context->question, $context->queryVector, $candidates)
                : $this->keywordSearch->search($context->user, $context->question, $context->queryVector, $candidates);
        } catch (QueryException $exception) {
            // Le message d'une QueryException cite le SQL et ses valeurs (les mots de la question) : jamais journalisé.
            Log::warning('Recherche par mots-clés indisponible : recherche par le sens seule.', [
                'error' => $exception::class,
                'code' => $exception->getCode(),
            ]);

            return [];
        }
    }
}
