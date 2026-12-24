<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Mesures de qualité de la recherche : rappel@k, rang du premier bon résultat (MRR) et
 * analyse d'un seuil de distance pour répondre « je ne trouve pas ».
 *
 * Un résultat est `{document, content, distance}` (distance cosinus, plus petit = plus proche).
 */
final class Scoring
{
    /**
     * Pour chaque passage attendu, son rang (à partir de 1) dans la liste de résultats, ou null.
     *
     * @param  list<array{document: string, anchor: string}>  $expected
     * @param  list<array{document: string, content: string, distance: float}>  $results
     * @return list<int|null>
     */
    public static function ranks(array $expected, array $results): array
    {
        $ranks = [];

        foreach ($expected as $passage) {
            $rank = null;

            foreach ($results as $position => $result) {
                if (Question::chunkMatches($passage, $result['document'], $result['content'])) {
                    $rank = $position + 1;
                    break;
                }
            }

            $ranks[] = $rank;
        }

        return $ranks;
    }

    /**
     * Résumé d'une question : trouvée (au moins un bon passage dans les k premiers), complète (tous),
     * rang du premier bon passage et inverse de ce rang.
     *
     * @param  list<int|null>  $ranks
     * @return array{hit: bool, complete: bool, coverage: float, firstRank: int|null, reciprocalRank: float}
     */
    public static function summarize(array $ranks, int $k): array
    {
        $found = array_filter($ranks, fn (?int $rank): bool => $rank !== null);
        $inTop = array_filter($found, fn (int $rank): bool => $rank <= $k);
        $first = $found === [] ? null : min($found);

        return [
            'hit' => $inTop !== [],
            'complete' => $ranks !== [] && count($inTop) === count($ranks),
            'coverage' => $ranks === [] ? 0.0 : count($inTop) / count($ranks),
            'firstRank' => $first,
            'reciprocalRank' => $first === null ? 0.0 : 1 / $first,
        ];
    }

    /**
     * Meilleur seuil de distance : une question est « acceptée » si son meilleur résultat est à une
     * distance ≤ seuil, « refusée » sinon. On cherche le seuil qui accepte le plus de questions avec
     * réponse tout en refusant le plus de questions sans réponse (exactitude équilibrée).
     *
     * @param  list<float>  $answerableBest  Meilleure distance de chaque question avec réponse.
     * @param  list<float>  $absentBest  Meilleure distance de chaque question sans réponse.
     * @return array{threshold: float|null, accepted: float, refused: float, balanced: float, separable: bool}
     */
    public static function bestThreshold(array $answerableBest, array $absentBest): array
    {
        if ($answerableBest === [] || $absentBest === []) {
            return ['threshold' => null, 'accepted' => 0.0, 'refused' => 0.0, 'balanced' => 0.0, 'separable' => false];
        }

        $candidates = array_unique([...$answerableBest, ...$absentBest]);
        sort($candidates);
        $best = ['threshold' => null, 'accepted' => 0.0, 'refused' => 0.0, 'balanced' => -1.0, 'separable' => false];

        foreach ($candidates as $threshold) {
            $accepted = count(array_filter($answerableBest, fn (float $distance): bool => $distance <= $threshold)) / count($answerableBest) * 1.0;
            $refused = count(array_filter($absentBest, fn (float $distance): bool => $distance > $threshold)) / count($absentBest) * 1.0;
            $balanced = ($accepted + $refused) / 2;

            if ($balanced > $best['balanced']) {
                $best = ['threshold' => $threshold, 'accepted' => $accepted, 'refused' => $refused, 'balanced' => $balanced, 'separable' => $accepted === 1.0 && $refused === 1.0];
            }
        }

        return $best;
    }

    /**
     * Distance cosinus entre deux vecteurs (1 - similarité).
     *
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public static function cosineDistance(array $a, array $b): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        foreach ($a as $index => $value) {
            $dot += $value * $b[$index];
            $normA += $value * $value;
            $normB += $b[$index] * $b[$index];
        }

        return $normA === 0.0 || $normB === 0.0 ? 1.0 : 1.0 - $dot / (sqrt($normA) * sqrt($normB));
    }
}
