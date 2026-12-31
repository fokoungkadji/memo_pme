<?php

namespace App\Ai\Data;

/**
 * Un morceau de document, prêt à être converti en vecteur (docs/ai.md § 9).
 *
 * `content` est la copie exacte du texte d'origine entre `start` (inclus) et `end` (exclu),
 * en caractères : `mb_substr($texte, $start, $end - $start) === $content`. Ces positions
 * servent à citer et à surligner la source. `section` et `tableHeader` sont du contexte
 * pour l'embedding seulement : ils ne sont jamais recopiés dans `content`.
 */
final readonly class DocumentChunk
{
    /**
     * @param  int  $index  Numéro d'ordre à partir de 0.
     * @param  ?string  $section  Dernier titre rencontré avant le début du morceau (le titre lui-même, s'il le commence).
     * @param  ?string  $tableHeader  Ligne d'en-tête du tableau dans lequel le morceau commence, quand elle n'est pas dans le morceau.
     */
    public function __construct(
        public int $index,
        public string $content,
        public int $start,
        public int $end,
        public ?string $section = null,
        public ?string $tableHeader = null,
    ) {}
}
