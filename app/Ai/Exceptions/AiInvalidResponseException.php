<?php

namespace App\Ai\Exceptions;

/**
 * Réponse invalide : JSON illisible, champ manquant, mauvaise dimension de vecteur.
 * Jamais retentée : le même appel donnerait la même réponse.
 */
final class AiInvalidResponseException extends AiProviderException
{
    public static function unreadable(string $provider): self
    {
        return new self("La réponse du serveur d’IA « {$provider} » est illisible (JSON attendu).", $provider);
    }

    public static function missingField(string $provider, string $field): self
    {
        return new self("La réponse du serveur d’IA « {$provider} » ne contient pas le champ « {$field} » attendu.", $provider);
    }

    public static function vectorCountMismatch(string $provider, int $expected, int $received): self
    {
        return new self("Le serveur d’IA « {$provider} » a renvoyé {$received} vecteurs pour {$expected} textes.", $provider);
    }

    public static function wrongDimension(string $provider, int $expected, int $received): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » a renvoyé un vecteur de {$received} dimensions au lieu de {$expected} (EMBED_DIM) : "
            .'vérifier EMBED_MODEL.',
            $provider,
        );
    }

    public function kind(): string
    {
        return 'invalid_response';
    }
}
