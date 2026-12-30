<?php

namespace App\Services\Rag\Answering;

/**
 * Texte d'un extrait après le filtre des ordres adressés à l'assistant.
 */
final readonly class FilteredText
{
    public function __construct(
        public string $text,
        public int $removedLines,
    ) {}
}
