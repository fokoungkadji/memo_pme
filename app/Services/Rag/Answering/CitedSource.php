<?php

namespace App\Services\Rag\Answering;

/**
 * Une source que la réponse cite vraiment (tâche 20.4), pour l'affichage du chat (tâche 21) :
 * le numéro de citation [n], le document, le morceau et ses positions dans le texte du document.
 * Le texte de l'extrait n'en fait pas partie (il se relit dans `document_chunks`).
 */
final readonly class CitedSource
{
    public function __construct(
        public int $number,
        public int $documentId,
        public string $documentTitle,
        public int $chunkId,
        public int $startOffset,
        public int $endOffset,
    ) {}
}
