<?php

namespace App\Enums;

/**
 * Ce qu'il reste d'une source d'ancienne réponse (docs/ai.md § 23) : le texte de l'extrait n'est
 * jamais recopié, il se relit dans `document_chunks` tant que le morceau existe.
 *
 * - disponible : le morceau existe encore ;
 * - document supprimé : on ne garde que le titre, le numéro et les positions ;
 * - passage modifié : le document existe, mais une réindexation a remplacé ce passage.
 */
enum SourceAvailability: string
{
    case Available = 'available';
    case DocumentDeleted = 'document_deleted';
    case PassageChanged = 'passage_changed';

    public function label(): string
    {
        return match ($this) {
            self::Available => '',
            self::DocumentDeleted => __('assistant.sources.document_deleted'),
            self::PassageChanged => __('assistant.sources.passage_changed'),
        };
    }
}
