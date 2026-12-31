<?php

declare(strict_types=1);

namespace Scripts\RagEval;

use App\Ai\Data\ChatMessage;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\HybridChunkRetriever;
use App\Services\Rag\Answering\QuestionEmbedder;
use App\Services\Rag\ChunkMatch;
use App\Services\Rag\KeywordSearch;
use App\Services\Rag\ReciprocalRankFusion;
use App\Services\Rag\VectorSearch;
use Closure;
use InvalidArgumentException;
use RuntimeException;

/**
 * La recherche d'une question, étape par étape, avec les vraies classes (tâche 25.3b) : rang des
 * passages attendus dans chacune des trois listes, après la fusion RRF, puis parmi les extraits que
 * RagPromptBuilder enverrait vraiment pour chaque nombre d'extraits demandé. Temps en millisecondes.
 *
 * Le rang est cherché dans le contenu entier du morceau : un extrait que le prompt filtre ou raccourcit
 * (hors budget) compte comme reçu.
 */
final readonly class RetrievalProbe
{
    public function __construct(
        private QuestionEmbedder $embedder,
        private VectorSearch $vectorSearch,
        private KeywordSearch $keywordSearch,
        private PromptBuilder $promptBuilder,
    ) {}

    /**
     * @param  list<int>  $topKs
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException S'il y a moins de candidats que d'extraits : les listes ne seraient
     *                                  plus celles de HybridChunkRetriever.
     * @throws RuntimeException Si la fusion refaite ici diffère de celle de HybridChunkRetriever.
     */
    public function probe(User $user, Question $question, array $topKs, int $repeats): array
    {
        $candidates = (int) config('ai.rag.hybrid.candidates');

        if ($candidates < max($topKs)) {
            throw new InvalidArgumentException("Il faut au moins autant de candidats ({$candidates}) que d'extraits (".max($topKs).').');
        }

        [$vector, $embedMs] = $this->timed(fn (): array => $this->embedder->embed($question->text), 1);
        $lists = $this->lists($user, $question->text, $vector, $candidates);
        $fused = (new ReciprocalRankFusion((int) config('ai.rag.hybrid.rrf_k')))->fuse(array_values($lists), [
            (float) config('ai.rag.hybrid.vector_weight'),
            (float) config('ai.rag.hybrid.keyword_weight'),
            (float) config('ai.rag.synonyms.weight'),
        ], count($lists) * $candidates);
        $names = Document::query()->where('user_id', $user->id)->pluck('original_name', 'id')->all();
        // Contexte de recherche seulement : la réservation n'est jamais réglée, elle est supprimée à la fin
        // (sinon le compte garderait une question « en cours »).
        $reservation = CreditReservation::factory()->for($user)->create();

        try {
            $selections = [];
            // Un premier appel non chronométré : sans lui, le premier nombre d'extraits mesuré paraît plus lent.
            app()->make(HybridChunkRetriever::class)->retrieve((new AnswerContext($user, $question->text, $reservation))->withQueryVector($vector));

            foreach ($topKs as $topK) {
                $retriever = app()->make(HybridChunkRetriever::class, ['topK' => $topK]);
                $context = (new AnswerContext($user, $question->text, $reservation))->withQueryVector($vector);
                [$matches, $searchMs] = $this->timed(fn (): array => $retriever->retrieve($context), $repeats);
                $this->assertSameOrder($matches, array_slice($fused, 0, $topK), $question->id);
                [$prompt, $buildMs] = $this->timed(fn () => $this->promptBuilder->build($context->withMatches($matches)), $repeats);
                $selections[$topK] = [
                    'ranks' => $this->ranks($question, $prompt->sources, $names),
                    'documents' => array_map(fn (ChunkMatch $match): string => (string) ($names[$match->documentId] ?? '?'), $prompt->sources),
                    'characters' => array_sum(array_map(fn (ChunkMatch $match): int => mb_strlen($match->content), $prompt->sources)),
                    'estimated_tokens' => $prompt->estimatedTokens,
                    'search_ms' => $searchMs,
                    'build_ms' => $buildMs,
                    'messages' => array_map(fn (ChatMessage $message): array => ['role' => $message->role->value, 'content' => $message->content], $prompt->messages),
                ];
            }
        } finally {
            $reservation->delete();
        }

        return [
            'id' => $question->id,
            'category' => $question->category,
            'lists' => array_map(fn (array $matches): array => $this->ranks($question, $matches, $names), $lists),
            'fused_ranks' => $this->ranks($question, $fused, $names),
            'ranks' => $this->ranks($question, array_slice($fused, 0, $candidates), $names),
            'embed_ms' => $embedMs,
            'selections' => $selections,
        ];
    }

    /**
     * Les trois listes que HybridChunkRetriever fusionne (une recherche coupée par sa configuration est vide).
     *
     * @param  list<float>  $vector
     * @return array{vector: list<ChunkMatch>, keywords: list<ChunkMatch>, synonyms: list<ChunkMatch>}
     */
    private function lists(User $user, string $question, array $vector, int $candidates): array
    {
        $byKeywords = (float) config('ai.rag.hybrid.keyword_weight') > 0;
        $bySynonyms = config('ai.rag.synonyms.enabled') && (float) config('ai.rag.synonyms.weight') > 0;

        return [
            'vector' => $this->vectorSearch->search($user, $vector, $candidates),
            'keywords' => $byKeywords ? $this->keywordSearch->search($user, $question, $vector, $candidates) : [],
            'synonyms' => $bySynonyms ? $this->keywordSearch->searchSynonyms($user, $question, $vector, $candidates) : [],
        ];
    }

    /**
     * @param  list<ChunkMatch>  $matches
     * @param  array<int, string>  $names
     * @return list<?int>
     */
    private function ranks(Question $question, array $matches, array $names): array
    {
        return Scoring::ranks($question->expected, array_map(fn (ChunkMatch $match): array => [
            'document' => (string) ($names[$match->documentId] ?? ''),
            'content' => $match->content,
            'distance' => $match->distance,
        ], $matches));
    }

    /**
     * @param  list<ChunkMatch>  $retrieved
     * @param  list<ChunkMatch>  $fused
     */
    private function assertSameOrder(array $retrieved, array $fused, string $id): void
    {
        $ids = fn (array $matches): array => array_map(fn (ChunkMatch $match): int => $match->chunkId, $matches);

        if ($ids($retrieved) !== $ids($fused)) {
            throw new RuntimeException("La fusion du banc diffère de celle de la recherche pour {$id}.");
        }
    }

    /**
     * Résultat et temps médian de `$repeats` appels.
     *
     * @return array{mixed, float}
     */
    private function timed(Closure $call, int $repeats): array
    {
        $times = [];

        for ($repeat = 0; $repeat < max(1, $repeats); $repeat++) {
            $started = hrtime(true);
            $result = $call();
            $times[] = (hrtime(true) - $started) / 1e6;
        }

        return [$result, round(RetrievalMetrics::percentile($times, 50), 2)];
    }
}
