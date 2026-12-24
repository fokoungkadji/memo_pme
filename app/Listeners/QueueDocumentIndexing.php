<?php

namespace App\Listeners;

use App\Events\DocumentTextExtracted;
use App\Jobs\StartDocumentIndexing;
use Throwable;

class QueueDocumentIndexing
{
    /**
     * Met l'indexation en file dès que le texte est extrait.
     *
     * Si la file refuse le job, l'extraction (déjà enregistrée) n'échoue pas pour autant :
     * l'erreur est rapportée et le document reste « en attente d'indexation » (la
     * réindexation en masse de la tâche 19.4 le reprendra).
     */
    public function handle(DocumentTextExtracted $event): void
    {
        try {
            StartDocumentIndexing::dispatch($event->document->id);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
