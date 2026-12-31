<?php

namespace App\Enums;

/**
 * D'où vient la date d'un document transmise au modèle (docs/ai.md § 16) : saisie par
 * l'utilisateur, trouvée au début du texte, ou date de dépôt à défaut.
 */
enum DocumentDateSource: string
{
    case User = 'user';
    case Text = 'text';
    case Upload = 'upload';
}
