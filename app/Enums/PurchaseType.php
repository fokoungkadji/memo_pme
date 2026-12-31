<?php

namespace App\Enums;

/** Nature d'un achat : un pack de requêtes ou un abonnement. */
enum PurchaseType: string
{
    case CreditPack = 'credit_pack';
    case Subscription = 'subscription';
}
