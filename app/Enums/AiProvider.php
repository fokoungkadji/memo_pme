<?php

namespace App\Enums;

/**
 * Fournisseurs d'IA acceptés dans LLM_PROVIDER et EMBED_PROVIDER.
 * Ajouter un fournisseur : un cas ici et sa ligne dans App\Ai\AiProviderFactory.
 */
enum AiProvider: string
{
    case Ollama = 'ollama';

    /** Réponses prévisibles, sans appel réseau : tests et CI seulement (refusé en production). */
    case Fake = 'fake';

    /**
     * Le fournisseur répond depuis un serveur : il lui faut une adresse et un modèle.
     */
    public function needsServer(): bool
    {
        return $this !== self::Fake;
    }

    /**
     * Les valeurs acceptées, pour les messages d'erreur : « ollama, fake ».
     */
    public static function acceptedValues(): string
    {
        return implode(', ', array_map(fn (self $provider): string => $provider->value, self::cases()));
    }
}
