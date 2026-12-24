<?php

namespace App\Services\Rag;

use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Support\DocumentProgress;

/**
 * Construit l'état affiché d'un document : ajoute à ses colonnes la pause du chat et le début du
 * passage, deux lectures de cache faites seulement pour un document en cours d'indexation.
 */
class DocumentProgressResolver
{
    public function __construct(
        private readonly IndexingPause $pause,
        private readonly IndexingTimer $timer,
    ) {}

    public function for(Document $document): DocumentProgress
    {
        $run = $document->indexing_run;

        if ($document->indexing_status !== IndexingStatus::Processing || $run === null) {
            return DocumentProgress::for($document);
        }

        return DocumentProgress::for(
            $document,
            paused: $this->pause->isPaused($run),
            startedAt: $this->timer->startedAt($run),
        );
    }
}
