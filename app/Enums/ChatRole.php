<?php

namespace App\Enums;

/**
 * Rôle d'un message envoyé au modèle de génération : les consignes (système)
 * ou la demande (utilisateur, avec les extraits trouvés par la recherche).
 */
enum ChatRole: string
{
    case System = 'system';
    case User = 'user';
}
