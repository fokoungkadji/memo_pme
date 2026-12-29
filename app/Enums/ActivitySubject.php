<?php

namespace App\Enums;

/**
 * Type de la cible d'une action du journal (`activity_logs.subject_type`) : le compte
 * désactivé ou supprimé, le document déposé, supprimé ou consulté (avec son titre du moment
 * dans `subject_label`), la facture téléchargée, la conversation supprimée (son identifiant seulement : jamais de titre),
 * la ligne de la grille tarifaire de l'IA ajoutée (son identifiant seulement : ni modèle ni montant).
 *
 * La colonne `subject_id` n'a pas de clé étrangère : la ligne garde l'identifiant de
 * la cible après sa suppression (« utilisateur n° 12 »).
 */
enum ActivitySubject: string
{
    case User = 'user';
    case Document = 'document';
    case Invoice = 'invoice';
    case Conversation = 'conversation';
    case AiPricing = 'ai_pricing';
}
