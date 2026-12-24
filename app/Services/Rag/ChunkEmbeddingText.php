<?php

namespace App\Services\Rag;

use Illuminate\Container\Attributes\Config;

/**
 * Texte envoyé au modèle d'embeddings pour un morceau : le préfixe de tâche du
 * modèle (« search_document: » pour nomic-embed-text), puis le contexte (section,
 * en-tête de tableau), puis le contenu.
 *
 * Ce texte ne sert qu'au calcul du vecteur : `content` reste la copie exacte du
 * document, c'est lui qu'on cite à l'utilisateur.
 */
class ChunkEmbeddingText
{
    public function __construct(
        #[Config('ai.embeddings.document_prefix')]
        private readonly string $prefix = '',
    ) {}

    public function build(string $content, ?string $section = null, ?string $tableHeader = null): string
    {
        $parts = [];

        // Un titre qui commence déjà le morceau n'est pas répété.
        if ($section !== null && $section !== '' && ! str_starts_with($content, $section)) {
            $parts[] = $section;
        }

        if ($tableHeader !== null && $tableHeader !== '') {
            $parts[] = $tableHeader;
        }

        $parts[] = $content;
        $text = implode("\n", $parts);

        return $this->prefix === '' ? $text : $this->prefix.' '.$text;
    }
}
