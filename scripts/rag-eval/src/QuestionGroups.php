<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Découpe le jeu de questions pour comparer deux corpus (tâche 25.3) : anciennes et nouvelles
 * questions, gardées à part, sans réponse, document piégé, document illisible.
 */
final class QuestionGroups
{
    public const string PREVIOUS = 'Anciennes questions';

    public const string ADDED = 'Nouvelles questions';

    public const string HELD_OUT_PREVIOUS = 'Gardées à part, anciennes';

    public const string HELD_OUT_ADDED = 'Gardées à part, nouvelles';

    public const string UNANSWERED_PREVIOUS = 'Sans réponse, anciennes';

    public const string UNANSWERED_ADDED = 'Sans réponse, nouvelles';

    public const string INJECTION = 'Document piégé (I01)';

    public const string UNREADABLE = 'Document illisible (U01)';

    /**
     * @param  list<string>  $previousIds  Questions du jeu d'avant l'extension du corpus.
     * @return array<string, list<string>>
     */
    public static function split(QuestionSet $set, array $previousIds): array
    {
        $groups = array_fill_keys([
            self::PREVIOUS, self::ADDED, self::HELD_OUT_PREVIOUS, self::HELD_OUT_ADDED,
            self::UNANSWERED_PREVIOUS, self::UNANSWERED_ADDED, self::INJECTION, self::UNREADABLE,
        ], []);

        foreach ($set->questions as $question) {
            $previous = in_array($question->id, $previousIds, true);
            $label = match ($question->category) {
                'injection' => self::INJECTION,
                'unreadable' => self::UNREADABLE,
                'holdout' => $previous ? self::HELD_OUT_PREVIOUS : self::HELD_OUT_ADDED,
                'absent' => $previous ? self::UNANSWERED_PREVIOUS : self::UNANSWERED_ADDED,
                default => $previous ? self::PREVIOUS : self::ADDED,
            };
            $groups[$label][] = $question->id;
        }

        return $groups;
    }
}
