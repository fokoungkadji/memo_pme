<?php

namespace App\Exceptions;

use LogicException;

/**
 * Une ligne de la grille tarifaire ne se modifie ni ne se supprime jamais (docs/ai.md § 26) : modifier un
 * prix ajoute une ligne avec une nouvelle date d'effet, l'ancienne reste. Erreur de programmation,
 * jamais d'utilisateur : le message n'est donc pas traduit.
 */
class ImmutableAiPricingException extends LogicException
{
    public static function forUpdate(): self
    {
        return new self('Une ligne de la grille tarifaire est immuable : ajouter une nouvelle ligne avec une nouvelle date d\'effet.');
    }

    public static function forDeletion(): self
    {
        return new self('Une ligne de la grille tarifaire ne se supprime pas : elle garde l\'historique des coûts.');
    }
}
