<?php

namespace App\Enums;

/** État d'un abonnement ; résilié, il reste utilisable jusqu'à la fin de la période payée. */
enum SubscriptionStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
