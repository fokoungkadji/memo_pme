<?php

namespace App\Enums;

/**
 * Étape d'une réponse annoncée pendant le flux (indicateur d'étapes de la tâche 21) :
 * recherche dans les documents (embedding et recherche), puis rédaction par le modèle.
 * L'attente dans la file est annoncée à part, par le rappel `onWaiting` (position).
 */
enum AnswerStage: string
{
    case Searching = 'searching';
    case Generating = 'generating';
}
