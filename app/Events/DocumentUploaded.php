<?php

namespace App\Events;

use App\Models\Document;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un document vient d'être déposé (fichier enregistré et ligne créée).
 *
 * Point d'accroche de l'extraction du texte : la tâche 12 y branchera un listener
 * (extraction, découpage en morceaux, embeddings). Émis après la validation de la
 * transaction, pour qu'un listener ne lise jamais un document annulé.
 */
class DocumentUploaded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Document $document) {}
}
