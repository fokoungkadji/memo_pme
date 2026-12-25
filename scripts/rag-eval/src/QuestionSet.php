<?php

declare(strict_types=1);

namespace Scripts\RagEval;

use InvalidArgumentException;

/**
 * Le jeu de questions (demo/corpus/questions.json), lu et vérifié.
 */
final readonly class QuestionSet
{
    public const array CATEGORIES = ['simple', 'multi', 'synonym', 'table', 'absent', 'unreadable', 'injection'];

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

                $expected[] = ['document' => $item['document'], 'anchor' => $item['anchor']];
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

            $ids[$id] = true;
            $questions[] = new Question($id, $category, (string) $row['question'], $expected, $row['defense'] ?? null, $row['preferred'] ?? null, $forbidden);
        }

        return new self($questions);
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
