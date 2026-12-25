<?php

declare(strict_types=1);

namespace Scripts\RagEval;

use Closure;

/**
 * Chiffres d'une évaluation en plusieurs passes (tâche 20.6). Chaque passe pose toutes les questions une
 * fois ; un taux est calculé par passe, puis on donne sa moyenne et son écart entre les passes.
 */
final class RunStatistics
{
    /**
     * @param  list<TrialResult>  $results
     * @param  Closure(TrialResult): ?bool  $metric  null = ne s'applique pas à cet essai.
     */
    public static function rate(array $results, Closure $metric): Spread
    {
        $rates = [];

        foreach (self::byRun($results) as $ofRun) {
            $values = array_values(array_filter(array_map($metric, $ofRun), fn (?bool $value): bool => $value !== null));

            if ($values !== []) {
                $rates[] = (float) (count(array_filter($values)) / count($values));
            }
        }

        return Spread::of($rates);
    }

    /**
     * Temps moyen de chaque passe (essais sans valeur ignorés), puis moyenne et écart entre les passes.
     *
     * @param  list<TrialResult>  $results
     * @param  Closure(TrialResult): ?int  $time
     */
    public static function time(array $results, Closure $time): Spread
    {
        $means = [];

        foreach (self::byRun($results) as $ofRun) {
            $values = array_values(array_filter(array_map($time, $ofRun), fn (?int $value): bool => $value !== null));

            if ($values !== []) {
                $means[] = (float) (array_sum($values) / count($values));
            }
        }

        return Spread::of($means);
    }

    /**
     * @param  list<TrialResult>  $results
     * @param  Closure(TrialResult): ?bool  $metric
     * @return array<string, array{success: int, total: int}>
     */
    public static function perQuestion(array $results, Closure $metric): array
    {
        $counts = [];

        foreach ($results as $result) {
            $value = $metric($result);

            if ($value === null) {
                continue;
            }

            $counts[$result->questionId] ??= ['success' => 0, 'total' => 0];
            $counts[$result->questionId]['total']++;
            $counts[$result->questionId]['success'] += $value ? 1 : 0;
        }

        return $counts;
    }

    /**
     * @param  list<int|float>  $values
     */
    public static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }

        sort($values);
        $middle = intdiv(count($values), 2);

        return (float) (count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2);
    }

    /**
     * @param  list<TrialResult>  $results
     * @return array<int, list<TrialResult>>
     */
    private static function byRun(array $results): array
    {
        $runs = [];

        foreach ($results as $result) {
            $runs[$result->run][] = $result;
        }

        ksort($runs);

        return $runs;
    }
}
