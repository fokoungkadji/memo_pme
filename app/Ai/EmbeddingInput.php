<?php

namespace App\Ai;

use InvalidArgumentException;

/**
 * Règles communes aux textes envoyés à un modèle d'embeddings (Ollama et faux
 * fournisseur) : au moins un texte, et aucun texte vide ou fait d'espaces, dont
 * le vecteur ne voudrait rien dire. Le message ne cite jamais les textes.
 */
final class EmbeddingInput
{
    /**
     * @param  array<int, string>  $texts
     *
     * @throws InvalidArgumentException
     */
    public static function assertUsable(array $texts): void
    {
        if ($texts === []) {
            throw new InvalidArgumentException('Il faut au moins un texte pour calculer des embeddings.');
        }

        foreach ($texts as $position => $text) {
            if (preg_match('/^[\s\p{Z}\p{Cc}\p{Cf}]*$/u', $text) === 1) {
                throw new InvalidArgumentException("Le texte n°{$position} est vide ou ne contient que des espaces.");
            }
        }
    }
}
