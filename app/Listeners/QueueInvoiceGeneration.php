<?php

namespace App\Listeners;

use App\Events\PurchaseCompleted;
use App\Jobs\GenerateInvoice;
use Throwable;

class QueueInvoiceGeneration
{
    /**
     * Met la génération de la facture en file : le paiement ne l'attend pas.
     *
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
