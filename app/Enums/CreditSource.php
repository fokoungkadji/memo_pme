<?php

namespace App\Enums;

/**
 * D'où vient la requête consommée. La réservation la garde pour la rendre à la bonne
 * source si la réponse échoue.
 */
enum CreditSource: string
{
    case Free = 'free';
    case Subscription = 'subscription';
    case Credits = 'credits';
}
