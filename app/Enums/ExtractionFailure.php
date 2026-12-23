<?php

namespace App\Enums;

/**
 * Cause d'un échec de l'extraction, enregistrée avec le document.
 *
 * Seule la cause est gardée en base, jamais le message technique (il part dans le
 * journal Laravel) : l'utilisateur voit le message simple associé à la cause.
 */
enum ExtractionFailure: string
{
    case ScannedPdf = 'scanned_pdf';
    case ProtectedPdf = 'protected_pdf';
    case Corrupted = 'corrupted';
    case UnsafeArchive = 'unsafe_archive';
    case NoText = 'no_text';
    case TooMuchText = 'too_much_text';
    case Timeout = 'timeout';
    case ResourceLimit = 'resource_limit';
    case Unknown = 'unknown';

    public function message(): string
    {
        return __('documents.extraction.failures.'.$this->value);
    }

    /**
     * Un document qui a fait tomber le worker (mémoire épuisée) le ferait tomber à
     * nouveau : pas de bouton « Réessayer », l'utilisateur doit changer le fichier.
     */
    public function canBeRetried(): bool
    {
        return $this !== self::ResourceLimit;
    }
}
