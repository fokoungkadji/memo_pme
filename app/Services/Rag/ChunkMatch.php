<?php

namespace App\Services\Rag;

use App\Support\DocumentDate;

/**
 * Un morceau trouvé par la recherche vectorielle, avec sa distance cosinus à la question
 * (0 = même direction, 1 = sans rapport, 2 = opposé), sa place dans le document et la date de
 * celui-ci (transmise au modèle, tâche 20.3).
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
        public ?DocumentDate $documentDate = null,
    ) {}
}
