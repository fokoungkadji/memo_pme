<?php

namespace App\Enums;

/**
 * État d'une requête réservée pour une question : réservée au début, puis confirmée
 * (réponse utile) ou rendue (échec). Un état final ne change plus.
 */
enum ReservationStatus: string
{
    case Reserved = 'reserved';
    case Confirmed = 'confirmed';
    case Refunded = 'refunded';
}
