<?php

namespace App\Enums;

/**
 * Ce qu'une erreur du fournisseur d'IA autorise comme nouvelle tentative.
 * Seules les erreurs qui arrivent AVANT le premier octet de la réponse peuvent
 * être retentées : après, le texte est déjà en route vers l'utilisateur.
 */
enum AiRetry
{
    /** Jamais : réponse invalide, délai de génération dépassé, configuration fausse. */
    case Never;

    /** Erreur passagère (connexion refusée, 429, 503) : retentée pour toute demande. */
    case Transient;

    /** Retentée seulement si la demande est courte et sans effet de bord (embeddings). */
    case IdempotentOnly;
}
