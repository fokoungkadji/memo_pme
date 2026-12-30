<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Questions qui répondent proprement à tous leurs essais (tâche 25.3, pour la démonstration) : bonne
 * réponse, bonne source, aucune citation inventée, aucun refus ajouté en fin de réponse. Le juge ne
 * voit pas une autre valeur inventée à côté de la bonne : les réponses retenues se relisent à la main.
 */
final class DemoCandidates
{
    /**
     * @param  list<TrialResult>  $results
     * @param  list<Trial>  $trials
     * @param  int  $runs  Passes prévues : une mesure interrompue ne donne pas de candidat à moitié mesuré.
     * @return array<string, array{trials: int, meanTotalMs: int, firstPassTotalMs: ?int}>
     */
    public static function of(array $results, array $trials, int $runs): array
    {
        $refused = [];

        foreach ($trials as $trial) {
            if (DefectScanner::inspect($trial->answer)['refusal'] !== null) {
                $refused[$trial->questionId] = true;
            }
        }

        $byQuestion = [];

        foreach ($results as $result) {
            $byQuestion[$result->questionId][] = $result;
        }

        $candidates = [];

        foreach ($byQuestion as $id => $ofQuestion) {
            $clean = ! isset($refused[$id]) && count($ofQuestion) >= $runs && array_all(
                $ofQuestion,
                fn (TrialResult $r): bool => $r->correct && $r->sourceOk !== false && ! $r->inventedCitation,
            );

            if (! $clean) {
                continue;
            }

            $totals = array_map(fn (TrialResult $r): int => $r->totalMs, $ofQuestion);
            $first = array_find($ofQuestion, fn (TrialResult $r): bool => $r->run === 1);
            $candidates[$id] = [
                'trials' => count($ofQuestion),
                'meanTotalMs' => (int) round(array_sum($totals) / count($totals)),
                'firstPassTotalMs' => $first?->totalMs,
            ];
        }

        return $candidates;
    }
}
