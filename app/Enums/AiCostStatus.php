<?php

namespace App\Enums;

/**
 * État du coût estimé d'une requête IA (docs/ai.md § 26). Colonne `ai_requests.cost_status` ; NULL tant que
 * le coût n'a pas été calculé (lignes antérieures au calcul du coût, ou calcul en panne).
 *
 * Le coût affiché est celui de la génération seulement : les embeddings ne sont pas comptés.
 */
enum AiCostStatus: string
{
    /**
     * Calculé avec les tokens lus dans la réponse de l'API.
     */
    case Computed = 'computed';

    /**
     * Calculé avec des tokens estimés à partir du texte (réponse arrêtée ou coupée après du texte, API sans compteurs).
     */
    case Estimated = 'estimated';

    /**
     * Aucun prix en vigueur pour ce modèle à cette date : coût vide, à signaler à l'administrateur.
     */
    case NoPrice = 'no_price';

    /**
     * Un prix existe, mais ni tokens lus ni texte à estimer (échec, arrêt avant le premier mot) : coût vide.
     */
    case NoTokens = 'no_tokens';

    /**
     * Vrai quand un montant est enregistré (calculé ou estimé).
     */
    public function hasAmount(): bool
    {
        return $this === self::Computed || $this === self::Estimated;
    }
}
