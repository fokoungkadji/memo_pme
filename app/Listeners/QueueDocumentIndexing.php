<?php

namespace App\Listeners;

use App\Events\DocumentTextExtracted;
use App\Jobs\StartDocumentIndexing;
use Throwable;

/** Met l'indexation d'un document en file dès que son texte est extrait. */
class QueueDocumentIndexing
{
    /**
     * Si la file refuse le job, l'extraction (déjà enregistrée) n'échoue pas pour autant :
     * l'erreur est rapportée et le document reste « en attente d'indexation », repris par la
     * commande `documents:index-pending`.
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
