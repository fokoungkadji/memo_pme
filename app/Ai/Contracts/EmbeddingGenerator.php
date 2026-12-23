<?php

namespace App\Ai\Contracts;

use App\Ai\Data\EmbeddingResult;

/**
 * Modèle d'embeddings. Le code métier ne connaît que ce contrat :
 * l'implémentation est choisie par EMBED_PROVIDER (App\Ai\AiProviderFactory),
 * séparément du modèle de génération.
 *
 * Chaque vecteur a EMBED_DIM dimensions (vérifié contre la colonne VECTOR de
 * document_chunks avant le premier usage).
 */
interface EmbeddingGenerator
{
    /**
     * Le vecteur d'un seul texte (`EmbeddingResult::first()`).
     */
    public function embed(string $text): EmbeddingResult;

    /**
     * Les vecteurs de plusieurs textes, dans le même ordre. L'implémentation
     * découpe elle-même en lots de `ai.embeddings.batch_size` textes.
     * Une liste vide est refusée (InvalidArgumentException).
     *
     * @param  list<string>  $texts
     */
    public function embedMany(array $texts): EmbeddingResult;
}
