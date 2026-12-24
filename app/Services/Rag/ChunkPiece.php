<?php

namespace App\Services\Rag;

/**
 * Plus petite unité du découpage : une phrase, un élément de liste, une ligne ou cellule
 * de tableau, un titre ou un mot. Un morceau est toujours fait de pièces entières.
 * Les positions sont des octets du texte d'origine ; elles deviennent des caractères
 * à l'assemblage.
 */
final readonly class ChunkPiece
{
    public function __construct(
        public int $byteStart,
        public int $byteEnd,
        public bool $startsParagraph,
        public bool $isTableRow,
        public bool $isHeading,
        public ?string $section,
        public ?int $tableId,
        public ?string $tableHeader,
        public bool $isHeaderRow,
    ) {}
}
