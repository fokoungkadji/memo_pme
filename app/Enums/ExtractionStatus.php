<?php

namespace App\Enums;

/**
 * Étape de l'extraction du texte d'un document (job ExtractDocumentText).
 */
enum ExtractionStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    /**
     * L'extraction n'est pas terminée : la page se met à jour toute seule (wire:poll).
     */
    public function isInProgress(): bool
    {
        return $this === self::Pending || $this === self::Processing;
    }

    public function label(): string
    {
        return __('documents.extraction.statuses.'.$this->value);
    }
}
