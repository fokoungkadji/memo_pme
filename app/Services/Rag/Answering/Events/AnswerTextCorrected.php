<?php

namespace App\Services\Rag\Answering\Events;

/**
 * Le texte final d'une réponse est plus court que ce qui a été diffusé (tâche 20.5) : le modèle a
 * ajouté « je ne trouve pas » après une vraie réponse, la phrase est retirée. L'interface remplace le
 * texte affiché par `text`, qui est aussi ce qui est enregistré. Émis avant SourcesCited.
 */
final readonly class AnswerTextCorrected implements AnswerEvent
{
    public function __construct(public string $text) {}
}
