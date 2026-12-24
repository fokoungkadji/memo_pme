<?php

declare(strict_types=1);

namespace Scripts\RagEval;

use InvalidArgumentException;

/**
 * Le jeu de questions (demo/corpus/questions.json), lu et vérifié.
 */
final readonly class QuestionSet
{
    public const array CATEGORIES = ['simple', 'multi', 'synonym', 'table', 'absent', 'unreadable'];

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
        $questions = [];
        $ids = [];

        foreach ($data['questions'] ?? [] as $row) {
            $id = (string) ($row['id'] ?? '');
            $category = (string) ($row['category'] ?? '');

            if ($id === '' || isset($ids[$id])) {
                throw new InvalidArgumentException("Identifiant de question vide ou en double : {$id}");
            }

            if (! in_array($category, self::CATEGORIES, true)) {
                throw new InvalidArgumentException("Catégorie inconnue pour {$id} : {$category}");
            }

            $expected = array_values(array_map(
                fn (array $item): array => ['document' => (string) $item['document'], 'anchor' => (string) $item['anchor']],
                $row['expected'] ?? [],
            ));

            if ($category === 'absent' && $expected !== []) {
                throw new InvalidArgumentException("La question {$id} est « sans réponse » mais a des passages attendus.");
            }

            if ($category !== 'absent' && $expected === []) {
                throw new InvalidArgumentException("La question {$id} n'a aucun passage attendu.");
            }

            $ids[$id] = true;
            $questions[] = new Question($id, $category, (string) $row['question'], $expected, $row['defense'] ?? null, $row['preferred'] ?? null);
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
