<?php

namespace App\Enums;

/**
 * Pourquoi une question reçoit une réponse « je ne trouve pas » sans que le modèle soit appelé
 * (docs/ai.md § 18). Chaque cause a son message français (`lang/fr/assistant.php`, clé `not_found.*`).
 *
 * - aucun document : le compte n'a rien déposé ;
 * - documents en préparation : aucun n'est prêt, au moins un est encore en extraction ou en indexation ;
 * - documents inutilisables : aucun n'est prêt et plus aucun n'est en préparation (tous en échec) ;
 * - rien trouvé : des documents sont prêts, mais la recherche n'a rendu aucun passage.
 *
 * Dès qu'au moins un document est prêt, la recherche se fait normalement sur les documents prêts,
 * même si d'autres sont en préparation ou en échec.
 */
enum NoSourcesReason: string
{
    case NoDocuments = 'no_documents';
    case DocumentsPreparing = 'documents_preparing';
    case DocumentsUnusable = 'documents_unusable';
    case NothingFound = 'nothing_found';

    public function message(): string
    {
        return __('assistant.not_found.'.$this->value);
    }
}
