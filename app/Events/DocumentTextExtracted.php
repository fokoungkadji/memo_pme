<?php

namespace App\Events;

use App\Models\Document;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le texte d'un document vient d'être extrait et enregistré.
 *
 * Point d'accroche du découpage en morceaux et des embeddings (tâche 19) : aucun
 * listener pour l'instant.
 */
class DocumentTextExtracted
{
    use Dispatchable;

    public function __construct(public Document $document) {}
}
