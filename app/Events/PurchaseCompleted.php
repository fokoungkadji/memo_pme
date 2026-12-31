<?php

namespace App\Events;

use App\Models\Purchase;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un achat vient de passer à « payé » (crédits ou abonnement déjà accordés). Émis une
 * seule fois par achat, y compris pour un renouvellement d'abonnement.
 *
 * Écouté par QueueInvoiceGeneration (facture) et LogPurchaseCompleted (journal).
 */
class PurchaseCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Purchase $purchase) {}
}
