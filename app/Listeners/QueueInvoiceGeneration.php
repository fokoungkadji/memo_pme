<?php

namespace App\Listeners;

use App\Events\PurchaseCompleted;
use App\Jobs\GenerateInvoice;
use Throwable;

/** Met la génération de la facture en file après un paiement : le paiement ne l'attend pas. */
class QueueInvoiceGeneration
{
    /**
     * Si la file refuse le job, l'achat (déjà payé) n'échoue pas pour autant : l'erreur est
     * rapportée et `billing:generate-missing-invoices` (planifiée) reprend l'achat sans facture.
     */
    public function handle(PurchaseCompleted $event): void
    {
        try {
            GenerateInvoice::dispatch($event->purchase);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
