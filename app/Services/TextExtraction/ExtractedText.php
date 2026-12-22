<?php

namespace App\Services\TextExtraction;

/**
 * Texte nettoyé d'un document et son nombre de mots.
 */
final readonly class ExtractedText
{
    public function __construct(
        public string $text,
        public int $wordCount,
    ) {}
}
