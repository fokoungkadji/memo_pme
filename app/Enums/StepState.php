<?php

namespace App\Enums;

/**
 * État d'une des trois étapes du parcours d'un document (extraction, indexation, prêt).
 *
 * Chaque état a un libellé : la couleur n'est jamais le seul signal.
 */
enum StepState: string
{
    case Done = 'done';
    case Current = 'current';
    case Waiting = 'waiting';
    case Upcoming = 'upcoming';
    case Failed = 'failed';

    /** Une étape précédente a échoué : elle n’aura pas lieu. */
    case Skipped = 'skipped';

    public function label(): string
    {
        return __('documents.progress.step_states.'.$this->value);
    }
}
