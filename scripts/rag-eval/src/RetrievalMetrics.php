<?php

declare(strict_types=1);

namespace Scripts\RagEval;

use InvalidArgumentException;

/**
 * Mesures d'un balayage de la recherche (tâche 25.3b) sur plusieurs questions à la fois. Une mesure est
 * un tableau « identifiant de question → rang de chaque passage attendu » (à partir de 1, null = absent).
 */
final class RetrievalMetrics
{
    /**
     * Questions avec au moins un bon passage (hits), avec tous (complete) et part moyenne des passages
     * attendus (coverage) dans les `$depth` premiers.
     *
     * @param  array<string, list<?int>>  $ranks
     * @return array{questions: int, hits: int, complete: int, coverage: float}
     */
    public static function recall(array $ranks, int $depth): array
    {
        $summaries = array_map(fn (array $of): array => Scoring::summarize($of, $depth), $ranks);

        return [
            'questions' => count($summaries),
            'hits' => count(array_filter($summaries, fn (array $summary): bool => $summary['hit'])),
            'complete' => count(array_filter($summaries, fn (array $summary): bool => $summary['complete'])),
            'coverage' => $summaries === [] ? 0.0 : (float) (array_sum(array_column($summaries, 'coverage')) / count($summaries)),
        ];
    }

    /**
     * Moyenne de l'inverse du rang du premier bon passage (0 si aucun).
     *
     * @param  array<string, list<?int>>  $ranks
     */
    public static function meanReciprocalRank(array $ranks): float
    {
        if ($ranks === []) {
            return 0.0;
        }

        return (float) (array_sum(array_map(fn (array $of): float => (float) Scoring::summarize($of, 1)['reciprocalRank'], $ranks)) / count($ranks));
    }

    /**
     * Comparaison appariée, question par question, de la part des passages attendus reçus.
     * Un passage qui change de rang sans entrer ni sortir ne change rien.
     *
     * @param  array<string, list<?int>>  $baseline
     * @param  array<string, list<?int>>  $candidate
     * @return array{improved: list<string>, unchanged: list<string>, degraded: list<string>}
     *
     * @throws InvalidArgumentException Si une question de la référence manque dans la mesure comparée.
     */
    public static function compare(array $baseline, int $baselineDepth, array $candidate, int $candidateDepth): array
    {
        $changes = ['improved' => [], 'unchanged' => [], 'degraded' => []];

        foreach ($baseline as $id => $ranks) {
            if (! isset($candidate[$id])) {
                throw new InvalidArgumentException("Question absente de la mesure comparée : {$id}");
            }

            $delta = Scoring::summarize($candidate[$id], $candidateDepth)['coverage'] <=> Scoring::summarize($ranks, $baselineDepth)['coverage'];
            $changes[match ($delta) {
                1 => 'improved',
                -1 => 'degraded',
                default => 'unchanged',
            }][] = (string) $id;
        }

        return $changes;
    }

    /**
     * Pour chaque passage attendu, son meilleur rang dans l'une des listes (les candidats réunis).
     *
     * @param  non-empty-list<list<?int>>  $lists
     * @return list<?int>
     */
    public static function bestRanks(array $lists): array
    {
        $best = [];

        foreach (array_keys($lists[0]) as $passage) {
            $found = array_filter(array_column($lists, $passage), fn (?int $rank): bool => $rank !== null);
            $best[] = $found === [] ? null : min($found);
        }

        return $best;
    }

    /**
     * Percentile par le rang le plus proche (50 = médiane, 95 = p95).
     *
     * @param  list<int|float>  $values
     *
     * @throws InvalidArgumentException Si la liste est vide.
     */
    public static function percentile(array $values, int $percentile): float
    {
        if ($values === []) {
            throw new InvalidArgumentException('Aucune valeur : pas de percentile.');
        }

        sort($values);

        return (float) $values[max(0, (int) ceil($percentile / 100 * count($values)) - 1)];
    }
}
