<?php

namespace App\Ai\Data;

/**
 * Un morceau de texte reçu pendant une génération en streaming.
 */
final readonly class TextChunk
{
    public function __construct(
        public string $text,
    ) {}
}
