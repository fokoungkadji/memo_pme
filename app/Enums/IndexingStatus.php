<?php

namespace App\Enums;

/**
 * Étape de l'indexation d'un document : découpage en morceaux, calcul des
 * embeddings, puis enregistrement (jobs StartDocumentIndexing et EmbedDocumentChunks).
 */
enum IndexingStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * L'indexation n'est pas terminée : la page pourra se mettre à jour toute seule.
     */
    public function isInProgress(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }

    public function label(): string
    {
        return __('documents.indexing.statuses.'.$this->value);
    }
}
