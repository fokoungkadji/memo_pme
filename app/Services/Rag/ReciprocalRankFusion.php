<?php

namespace App\Services\Rag;

/**
 * Fusion de plusieurs classements de morceaux (Reciprocal Rank Fusion) : chaque morceau reçoit,
 * pour chaque liste où il apparaît, poids / (k + rang), rang compté à partir de 1 ; les scores
 * s'additionnent. Seuls les rangs comptent, jamais les scores propres à chaque recherche
 * (distance cosinus, pertinence FULLTEXT), qui ne se comparent pas entre eux.
 *
 * Un morceau présent dans plusieurs listes n'est rendu qu'une fois, avec les données de la
 * première liste où il apparaît (la recherche vectorielle, qui porte la distance). À score égal :
 * le meilleur rang obtenu dans une liste, puis l'identifiant le plus petit (ordre stable).
 */
final readonly class ReciprocalRankFusion
{
    public function __construct(private int $k = 60) {}

    /**
     * @param  list<list<ChunkMatch>>  $rankings  Chaque liste du plus utile au moins utile.
     * @param  list<float>  $weights  Un poids par liste (0 = la liste ne compte pas).
     * @return list<ChunkMatch>
     */
    public function fuse(array $rankings, array $weights, int $limit): array
    {
        /** @var array<int, array{match: ChunkMatch, score: float, bestRank: int}> $fused */
        $fused = [];

        foreach ($rankings as $list => $matches) {
            $weight = $weights[$list] ?? 1.0;

            if ($weight <= 0.0) {
                continue;
            }

            foreach ($matches as $index => $match) {
                $rank = $index + 1;
                $entry = $fused[$match->chunkId] ?? ['match' => $match, 'score' => 0.0, 'bestRank' => $rank];
                $entry['score'] += $weight / ($this->k + $rank);
                $entry['bestRank'] = min($entry['bestRank'], $rank);
                $fused[$match->chunkId] = $entry;
            }
        }

        uasort($fused, fn (array $first, array $second): int => [$second['score'], $first['bestRank'], $first['match']->chunkId]
            <=> [$first['score'], $second['bestRank'], $second['match']->chunkId]);

        return array_slice(array_values(array_map(fn (array $entry): ChunkMatch => $entry['match'], $fused)), 0, max(0, $limit));
    }
}
