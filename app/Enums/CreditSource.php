<?php

namespace App\Enums;

/**
 * D'où vient la requête consommée. La tâche 20 le garde pour rembourser
 * la bonne source si le modèle de langage échoue.
 */
enum CreditSource: string
{
    case Free = 'free';
    case Subscription = 'subscription';
    case Credits = 'credits';
}
