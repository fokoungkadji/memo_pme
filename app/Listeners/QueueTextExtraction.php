<?php

namespace App\Listeners;

use App\Events\DocumentUploaded;
use App\Jobs\ExtractDocumentText;
use Throwable;

class QueueTextExtraction
{
    /**
     * Met l'extraction du texte en file : le dépôt ne l'attend pas.
     *
     * Si la file refuse le job, le dépôt (déjà enregistré) n'échoue pas pour autant :
     * l'erreur est rapportée et le document reste « en attente », repris ensuite par
     * `documents:extract-pending` (planifiée).
     */
    public function handle(DocumentUploaded $event): void
    {
        try {
            ExtractDocumentText::dispatch($event->document);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
