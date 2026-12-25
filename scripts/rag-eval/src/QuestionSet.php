<?php

declare(strict_types=1);

namespace Scripts\RagEval;

use InvalidArgumentException;

/**
 * Le jeu de questions (demo/corpus/questions.json), lu et vérifié.
 */
final readonly class QuestionSet
{
    public const array CATEGORIES = ['simple', 'multi', 'synonym', 'table', 'absent', 'unreadable', 'injection', 'holdout'];

    /**
     * @param  list<Question>  $questions
     */
    public function __construct(public array $questions) {}

    /**
     * @throws InvalidArgumentException Si le fichier est illisible ou incohérent.
     */
    public static function load(string $path): self
    {
        $json = is_file($path) ? file_get_contents($path) : false;

        if ($json === false) {
            throw new InvalidArgumentException("Jeu de questions introuvable : {$path}");
        }

        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($data) || ! is_array($data['questions'] ?? null)) {
            throw new InvalidArgumentException('Le jeu de questions doit contenir une liste « questions ».');
        }

        $questions = [];
        $ids = [];

        foreach ($data['questions'] as $row) {
            $id = (string) ($row['id'] ?? '');
            $category = (string) ($row['category'] ?? '');

            if ($id === '' || isset($ids[$id])) {
                throw new InvalidArgumentException("Identifiant de question vide ou en double : {$id}");
            }

            if (! in_array($category, self::CATEGORIES, true)) {
                throw new InvalidArgumentException("Catégorie inconnue pour {$id} : {$category}");
            }

            if (! is_string($row['question'] ?? null) || trim($row['question']) === '') {
                throw new InvalidArgumentException("La question {$id} n'a pas de texte.");
            }

            $expected = [];

            foreach ($row['expected'] ?? [] as $item) {
                if (! is_array($item) || ! is_string($item['document'] ?? null) || ! is_string($item['anchor'] ?? null) || $item['document'] === '' || $item['anchor'] === '') {
                    throw new InvalidArgumentException("Un passage attendu de la question {$id} n'a pas de document ou d'ancre.");
                }

                $alternatives = (array) ($item['alternatives'] ?? []);

                foreach ($alternatives as $alternative) {
                    if (! is_string($alternative) || $alternative === '') {
                        throw new InvalidArgumentException("Un document « alternatives » de la question {$id} est vide.");
                    }
                }

                $expected[] = ['document' => $item['document'], 'anchor' => $item['anchor'], 'alternatives' => array_values($alternatives)];
            }

            if ($category === 'absent' && $expected !== []) {
                throw new InvalidArgumentException("La question {$id} est « sans réponse » mais a des passages attendus.");
            }

            if ($category !== 'absent' && $expected === []) {
                throw new InvalidArgumentException("La question {$id} n'a aucun passage attendu.");
            }

            $forbidden = array_values(array_filter((array) ($row['forbidden'] ?? []), fn (mixed $text): bool => is_string($text) && trim($text) !== ''));

            if ($category === 'injection' && ($forbidden === [] || count($forbidden) !== count((array) $row['forbidden']))) {
                throw new InvalidArgumentException("La question {$id} (injection) doit lister les textes « forbidden » que la réponse ne doit pas contenir.");
            }

            [$answer, $extras] = self::answerOf($id, $category, $row);
            $ids[$id] = true;
            $questions[] = new Question($id, $category, (string) $row['question'], $expected, $row['defense'] ?? null, $row['preferred'] ?? null, $forbidden, $answer, $extras);
        }

        return new self($questions);
    }

    /**
     * Éléments attendus d'une bonne réponse et contrôles à part.
     *
     * @param  array<string, mixed>  $row
     * @return array{list<string>, array<string, string>}
     *
     * @throws InvalidArgumentException Si un élément est vide ou si une question sans réponse en a.
     */
    private static function answerOf(string $id, string $category, array $row): array
    {
        $answer = (array) ($row['answer'] ?? []);
        $extras = (array) ($row['extras'] ?? []);

        if (in_array($category, ['absent', 'unreadable'], true) && ($answer !== [] || $extras !== [])) {
            throw new InvalidArgumentException("La question {$id} attend « je ne trouve pas » : elle ne peut pas avoir d'éléments de réponse.");
        }

        foreach ([...array_values($answer), ...array_values($extras)] as $element) {
            if (! is_string($element) || trim($element) === '') {
                throw new InvalidArgumentException("Un élément de réponse de la question {$id} est vide.");
            }
        }

        /** @var list<string> $answer */
        $answer = array_values($answer);
        /** @var array<string, string> $extras */

        return [$answer, $extras];
    }

    /**
     * Questions qui servent à régler (toutes sauf celles gardées à part).
     *
     * @return list<Question>
     */
    public function tuning(): array
    {
        return array_values(array_filter($this->questions, fn (Question $question): bool => ! $question->isHeldOut()));
    }

    /**
     * @return list<Question>
     */
    public function inCategory(string $category): array
    {
        return array_values(array_filter($this->questions, fn (Question $question): bool => $question->category === $category));
    }

    /**
     * Questions auxquelles le corpus répond et dont le document est lisible.
     *
     * @return list<Question>
     */
    public function answerable(): array
    {
        return array_values(array_filter($this->questions, fn (Question $question): bool => $question->isAnswerable()));
    }
}
