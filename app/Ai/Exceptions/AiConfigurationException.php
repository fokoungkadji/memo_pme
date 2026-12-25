<?php

namespace App\Ai\Exceptions;

use App\Enums\AiProvider;
use RuntimeException;

/**
 * Configuration de l'IA absente ou invalide. Le message dit quelle variable
 * du .env corriger ; il est destiné à l'administrateur (journal, démarrage).
 */
class AiConfigurationException extends RuntimeException
{
    public static function emptyProvider(string $variable): self
    {
        return new self("{$variable} est vide : choisir le fournisseur (valeurs acceptées : ".AiProvider::acceptedValues().').');
    }

    public static function unknownProvider(string $variable, string $value): self
    {
        return new self("{$variable}={$value} n’est pas un fournisseur connu (valeurs acceptées : ".AiProvider::acceptedValues().').');
    }

    public static function missingUrl(string $variable): self
    {
        return new self("{$variable} est vide : indiquer l’adresse du serveur, par exemple http://localhost:11434.");
    }

    public static function urlNotHttp(string $variable): self
    {
        return new self("{$variable} doit être une adresse http:// ou https://, par exemple http://localhost:11434.");
    }

    public static function urlWithApiPath(string $variable): self
    {
        return new self("{$variable} doit être l’adresse de base du serveur, sans /v1 ni /api (par exemple http://localhost:11434).");
    }

    public static function missingModel(string $variable): self
    {
        return new self("{$variable} est vide : indiquer le modèle à utiliser.");
    }

    public static function missingDimension(): self
    {
        return new self('EMBED_DIM est vide ou invalide : indiquer la taille des vecteurs du modèle d’embeddings, un entier de 1 à 16383 (768 pour nomic-embed-text).');
    }

    public static function invalidKeepAlive(string $variable): self
    {
        return new self("{$variable} n’est pas une durée comprise par Ollama : écrire par exemple 10m, 1h30m, -1 (toujours) ou 0 (décharger aussitôt), ou laisser vide.");
    }

    public static function contextTooSmall(int $contextTokens, int $maxTokens, int $neededPromptTokens): self
    {
        return new self(
            "LLM_CONTEXT_TOKENS={$contextTokens} ne laisse pas assez de place au prompt avec LLM_MAX_TOKENS={$maxTokens} : "
            ."la consigne, la question la plus longue (AI_QUESTION_MAX_CHARACTERS) et un extrait demandent environ {$neededPromptTokens} tokens, "
            .'en plus de la réponse et d’une marge de 15 %. Augmenter LLM_CONTEXT_TOKENS, ou baisser LLM_MAX_TOKENS ou AI_QUESTION_MAX_CHARACTERS.',
        );
    }

    public static function fakeInProduction(string $variable): self
    {
        return new self("{$variable}=fake est interdit en production : le faux fournisseur ne sert qu’aux tests.");
    }

    public static function missingVectorColumn(): self
    {
        return new self('La colonne VECTOR de document_chunks est introuvable : lancer php artisan migrate.');
    }

    public static function dimensionMismatch(int $configured, int $column): self
    {
        return new self(
            "EMBED_DIM={$configured} mais la colonne VECTOR de document_chunks fait {$column} dimensions : "
            ."remettre EMBED_DIM={$column}, ou modifier la colonne par une migration et recalculer les embeddings.",
        );
    }
}
