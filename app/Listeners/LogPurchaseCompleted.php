<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Events\PurchaseCompleted;
use App\Services\ActivityLogger;

/** Écrit au journal d'activité chaque achat payé, renouvellements compris. */
class LogPurchaseCompleted
{
    public function __construct(private ActivityLogger $activityLogger) {}

    /**
     * Journalise l'achat payé. Ni montant ni référence de paiement : l'action suffit.
     */
    public function handle(PurchaseCompleted $event): void
    {
        $this->activityLogger->record(ActivityAction::PurchaseCompleted, $event->purchase->user);
    }
}
