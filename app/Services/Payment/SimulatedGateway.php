<?php

namespace App\Services\Payment;

use App\Contracts\PaymentGateway;
use App\Models\Purchase;
use App\Models\User;
use App\Support\Offer;
use Illuminate\Support\Str;

/**
 * Paiement de démonstration : aucun échange avec une banque, aucune donnée de carte.
 * Le résultat du paiement est choisi par l'utilisateur sur la page de paiement
 * (boutons « Simuler un paiement réussi » et « Simuler un échec »).
 */
class SimulatedGateway implements PaymentGateway
{
    public function createPayment(User $user, Offer $offer): string
    {
        return 'sim_'.Str::uuid()->toString();
    }

    /**
     * Le renouvellement simulé réussit toujours.
     */
    public function charge(Purchase $purchase): bool
    {
        return true;
    }
}
