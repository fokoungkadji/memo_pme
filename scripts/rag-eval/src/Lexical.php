<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Recherche par mots-clés (BM25) et fusion de deux classements (RRF), pour mesurer ce que
 * rapporterait une recherche hybride (mots-clés + sens) par rapport à la recherche vectorielle seule.
 *
 * Pas de racinisation savante : minuscules, accents retirés, mots vides français écartés, pluriel
 * (« s », « x ») retiré. C'est volontairement simple : on mesure l'apport des mots exacts.
 */
final class Lexical
{
    private const array STOP_WORDS = [
        'le', 'la', 'les', 'un', 'une', 'des', 'du', 'de', 'd', 'l', 'et', 'ou', 'a', 'au', 'aux', 'en', 'est', 'sont',
        'que', 'qui', 'quoi', 'quel', 'quelle', 'quels', 'quelles', 'ce', 'cet', 'cette', 'ces', 'se', 'sa', 'son', 'ses',
        'mon', 'ma', 'mes', 'je', 'il', 'elle', 'on', 'nous', 'vous', 'pour', 'par', 'sur', 'sous', 'dans', 'avec', 'sans',
        'ne', 'pas', 'plus', 'y', 'dois', 'doit', 'faut', 'puis', 'peut', 'faire', 'combien', 'quand', 'comment', 'ou',
        'si', 'qu', 's', 'c', 'n', 't', 'm', 'j', 'entre', 'leur', 'leurs', 'tout', 'toute', 'tous', 'etre', 'avoir',
    ];

    /**
     * @return list<string>
     */
    public static function tokenize(string $text): array
    {
        $lower = mb_strtolower($text);
        $plain = strtr($lower, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe',
        ]);
        $tokens = [];

        foreach (preg_split('/[^a-z0-9]+/', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (in_array($word, self::STOP_WORDS, true)) {
                continue;
            }

            if (strlen($word) > 3 && (str_ends_with($word, 's') || str_ends_with($word, 'x'))) {
                $word = substr($word, 0, -1);
            }

            $tokens[] = $word;
        }

        return $tokens;
    }

    /**
     * Score BM25 de chaque document (ici, chaque morceau) pour une question.
     *
     * @param  list<string>  $documents
     * @return list<float> Un score par document, dans le même ordre.
     */
    public static function bm25(array $documents, string $query, float $k1 = 1.5, float $b = 0.75): array
    {
        $tokenized = array_map(self::tokenize(...), $documents);
        $count = count($tokenized);
        $average = $count === 0 ? 0.0 : array_sum(array_map('count', $tokenized)) / $count;
        $frequency = [];

        foreach ($tokenized as $tokens) {
            foreach (array_unique($tokens) as $token) {
                $frequency[$token] = ($frequency[$token] ?? 0) + 1;
            }
        }

        $scores = array_fill(0, $count, 0.0);

        foreach (array_unique(self::tokenize($query)) as $term) {
            $containing = $frequency[$term] ?? 0;

            if ($containing === 0) {
                continue;
            }

            $idf = log(1 + ($count - $containing + 0.5) / ($containing + 0.5));

            foreach ($tokenized as $index => $tokens) {
                $termFrequency = count(array_filter($tokens, fn (string $token): bool => $token === $term));

                if ($termFrequency === 0) {
                    continue;
                }

                $length = count($tokens);
                $scores[$index] += $idf * ($termFrequency * ($k1 + 1)) / ($termFrequency + $k1 * (1 - $b + $b * ($average === 0.0 ? 1 : $length / $average)));
            }
        }

        return $scores;
    }

    /**
     * Fusion par rangs réciproques (RRF) de plusieurs classements d'indices.
     *
     * @param  list<list<int>>  $rankings  Chaque classement liste des indices, du meilleur au moins bon.
     * @return list<int> Indices fusionnés, du meilleur au moins bon.
     */
    public static function reciprocalRankFusion(array $rankings, int $constant = 60): array
    {
        $scores = [];

        foreach ($rankings as $ranking) {
            foreach ($ranking as $position => $index) {
                $scores[$index] = ($scores[$index] ?? 0.0) + 1 / ($constant + $position + 1);
            }
        }

        uksort($scores, fn (int $a, int $b): int => $scores[$b] <=> $scores[$a] ?: $a <=> $b);

        return array_keys($scores);
    }
}
