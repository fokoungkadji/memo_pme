<?php

namespace App\Services\Rag;

/**
 * Un morceau trouvé par la recherche vectorielle, avec sa distance cosinus à la question
 * (0 = même direction, 1 = sans rapport, 2 = opposé) et sa place dans le document.
 */
final readonly class ChunkMatch
{
    public function __construct(
        public int $chunkId,
        public int $documentId,
        public string $documentTitle,
        public int $position,
        public string $content,
        public int $startOffset,
        public int $endOffset,
        public ?string $section,
        public float $distance,
    ) {}
}
