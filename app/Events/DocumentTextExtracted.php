<?php

namespace App\Events;

use App\Models\Document;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le texte d'un document vient d'être extrait et enregistré.
 *
 * QueueDocumentIndexing l'écoute et met en file le découpage en morceaux et les embeddings.
 */
class DocumentTextExtracted
{
    use Dispatchable;

    public function __construct(public Document $document) {}
}
