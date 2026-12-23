<?php

namespace App\Contracts;

use App\Models\Purchase;
use App\Models\User;
use App\Support\Offer;

/**
 * Passerelle de paiement. Aujourd'hui `SimulatedGateway` (démonstration, aucun argent
 * ni carte) ; une passerelle réelle (Stripe en mode test, par exemple) n'aurait qu'à
 * implémenter ces deux méthodes et à être liée dans `AppServiceProvider`.
 *
 * Elle ne touche jamais aux soldes : c'est `PurchaseService` qui confirme un achat.
 */
interface PaymentGateway
{
    /**
     * Ouvre un paiement pour une offre et retourne sa référence (stockée dans
     * `purchases.payment_reference`, unique).
     */
    public function createPayment(User $user, Offer $offer): string;

    /**
     * Débite le titulaire sans qu'il soit présent (renouvellement d'abonnement).
     * Retourne false si le paiement est refusé.
     */
    public function charge(Purchase $purchase): bool;
}
