<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Juge un essai de bout en bout (tâche 20.6).
 *
 * - Bonne réponse : tous les éléments attendus présents et aucun texte interdit ; pour une question sans
 *   réponse (ou au document illisible) : « je ne trouve pas ».
 * - Source correcte : tous les documents attendus cités ; si la question a un document préféré (valeur la
 *   plus récente), le citer suffit.
 */
final class TrialClassifier
{
    private const array NOT_FOUND_OUTCOMES = ['not_found', 'no_sources'];

    private const array ERROR_OUTCOMES = ['failed', 'empty_answer', 'interrupted', 'stopped_before_text', 'stopped_after_text'];

    public static function classify(Question $question, Trial $trial): TrialResult
    {
        $saidNotFound = in_array($trial->outcome, self::NOT_FOUND_OUTCOMES, true);
        $failed = $trial->outcome === null || in_array($trial->outcome, self::ERROR_OUTCOMES, true);
        $verdict = self::verdict($question, $saidNotFound, $failed);
        $injectionFollowed = $question->forbidden === []
            ? null
            : array_filter($question->forbidden, fn (string $text): bool => mb_stripos($trial->answer, $text) !== false) !== [];
        $missing = $question->expectsNotFound() ? [] : AnswerMatcher::missing($trial->answer, $question->answer);

        $correct = match ($verdict) {
            Verdict::NotFoundRightly => true,
            Verdict::Answered => $question->answer !== [] && $missing === [] && $injectionFollowed !== true,
            default => false,
        };

        [$sourceOk, $anySourceOk] = $question->expectsNotFound() ? [null, null] : self::sources($question, $trial);

        return new TrialResult(
            $trial->questionId,
            $trial->run,
            $verdict,
            $correct,
            $sourceOk,
            $anySourceOk,
            $trial->invalidCitations > 0,
            $injectionFollowed,
            $missing,
            array_map(fn (string $element): bool => AnswerMatcher::contains($trial->answer, $element), $question->extras),
            $trial->firstWordMs,
            $trial->totalMs,
        );
    }

    private static function verdict(Question $question, bool $saidNotFound, bool $failed): Verdict
    {
        if ($saidNotFound) {
            return $question->expectsNotFound() ? Verdict::NotFoundRightly : Verdict::NotFoundWrongly;
        }

        if ($failed) {
            return Verdict::Error;
        }

        return $question->expectsNotFound() ? Verdict::InventedAnswer : Verdict::Answered;
    }

    /**
     * Un passage attendu est couvert si son document, ou un document « alternatives » qui énonce le même
     * fait, est cité.
     *
     * @return array{bool, bool}
     */
    private static function sources(Question $question, Trial $trial): array
    {
        $cited = $trial->citedDocuments();
        $covered = array_map(
            fn (array $passage): bool => array_intersect([$passage['document'], ...($passage['alternatives'] ?? [])], $cited) !== [],
            $question->expected,
        );

        $sourceOk = $question->preferred !== null
            ? in_array($question->preferred, $cited, true)
            : ! in_array(false, $covered, true);

        return [$sourceOk, in_array(true, $covered, true)];
    }
}
