<?php

namespace App\Events;

use App\Models\Purchase;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un achat vient de passer à « payé » (crédits ou abonnement déjà accordés). Émis une
 * seule fois par achat, y compris pour un renouvellement d'abonnement.
 *
 * Point d'accroche de la facture (tâche 16). Le journal l'écoute déjà.
 */
class PurchaseCompleted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Purchase $purchase) {}
}
