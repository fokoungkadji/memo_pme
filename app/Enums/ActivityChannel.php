<?php

namespace App\Enums;

/**
 * Origine d'une action du journal (`activity_logs.channel`) : le site ou l'API REST.
 * Vide pour une action lancée en console (commande, tâche planifiée, file d'attente).
 */
enum ActivityChannel: string
{
    case Web = 'web';
    case Api = 'api';
}
