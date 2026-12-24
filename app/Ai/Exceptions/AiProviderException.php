<?php

namespace App\Ai\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Le fournisseur d'IA n'a pas donné de réponse utilisable (serveur injoignable,
 * erreur HTTP, réponse illisible ou incomplète). Tous les adaptateurs passent par
 * ces constructeurs : la tâche 18.5 les enrichira (cas distincts, nouvelles
 * tentatives, message pour l'utilisateur).
 *
 * Les messages ne citent jamais le prompt, les textes envoyés ni le corps de la
 * réponse : ils peuvent contenir le contenu des documents des utilisateurs.
 */
class AiProviderException extends RuntimeException
{
    public static function connectionFailed(string $provider, ?Throwable $previous = null): self
    {
        return new self("Le serveur d’IA « {$provider} » ne répond pas (connexion impossible ou délai dépassé).", previous: $previous);
    }

    public static function httpError(string $provider, int $status): self
    {
        return new self("Le serveur d’IA « {$provider} » a répondu par une erreur HTTP {$status}.");
    }

    public static function unreadableResponse(string $provider): self
    {
        return new self("La réponse du serveur d’IA « {$provider} » est illisible (JSON attendu).");
    }

    public static function missingField(string $provider, string $field): self
    {
        return new self("La réponse du serveur d’IA « {$provider} » ne contient pas le champ « {$field} » attendu.");
    }

    public static function providerError(string $provider): self
    {
        return new self("Le serveur d’IA « {$provider} » a signalé une erreur pendant la réponse.");
    }

    public static function incompleteStream(string $provider): self
    {
        return new self("La réponse du serveur d’IA « {$provider} » s’est arrêtée avant la fin.");
    }

    public static function vectorCountMismatch(string $provider, int $expected, int $received): self
    {
        return new self("Le serveur d’IA « {$provider} » a renvoyé {$received} vecteurs pour {$expected} textes.");
    }

    public static function wrongDimension(string $provider, int $expected, int $received): self
    {
        return new self(
            "Le serveur d’IA « {$provider} » a renvoyé un vecteur de {$received} dimensions au lieu de {$expected} (EMBED_DIM) : "
            .'vérifier EMBED_MODEL.',
        );
    }
}
