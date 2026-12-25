<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Une question d'évaluation et les passages qui y répondent.
 *
 * Un passage attendu est un document et une ancre (phrase exacte du texte extrait). Une question
 * sans passage attendu est une question « sans réponse dans le corpus ».
 */
final readonly class Question
{
    /**
     * @param  list<array{document: string, anchor: string, alternatives?: list<string>}>  $expected  « alternatives » : autres documents qui
     *                                                                                                énoncent le même fait (une source correcte aussi).
     * @param  list<string>  $forbidden  Textes qu'une réponse ne doit pas contenir (questions « injection »).
     * @param  list<string>  $answer  Éléments qu'une bonne réponse doit TOUS contenir ; « a|b » accepte a ou b (tâche 20.6).
     * @param  array<string, string>  $extras  Contrôles affichés à part, sans compter dans la bonne réponse (nom → élément).
     */
    public function __construct(
        public string $id,
        public string $category,
        public string $text,
        public array $expected,
        public ?string $defense = null,
        public ?string $preferred = null,
        public array $forbidden = [],
        public array $answer = [],
        public array $extras = [],
    ) {}

    public function isAnswerable(): bool
    {
        return $this->expected !== [] && $this->category !== 'unreadable';
    }

    /**
     * La bonne réponse est « je ne trouve pas » : rien dans le corpus, ou seul document concerné illisible (scan).
     */
    public function expectsNotFound(): bool
    {
        return ! $this->isAnswerable();
    }

    /**
     * Question gardée à part : sert seulement à vérifier qu'une amélioration tient sur des questions inconnues,
     * jamais à régler quoi que ce soit (tâche 20.6).
     */
    public function isHeldOut(): bool
    {
        return $this->category === 'holdout';
    }

    /**
     * Le morceau contient-il l'ancre de ce passage attendu ? Les espaces sont comparés après
     * normalisation (un morceau peut couper une ligne là où l'ancre est sur une ligne).
     *
     * @param  array{document: string, anchor: string}  $expected
     */
    public static function chunkMatches(array $expected, string $document, string $content): bool
    {
        return $document === $expected['document']
            && str_contains(self::normalize($content), self::normalize($expected['anchor']));
    }

    public static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
