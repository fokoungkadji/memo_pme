<?php

namespace App\Services\Rag\Answering\Events;

use App\Services\Rag\Answering\CitedSource;

/**
 * Les sources que la réponse cite vraiment, émises une fois le texte terminé (tâche 20.4).
 * Liste vide si la réponse ne cite rien : le chat montre alors, repliés, les extraits consultés
 * (ceux de SourcesFound, « non cités par l'assistant »). Jamais émis après une erreur ou un arrêt.
 */
final readonly class SourcesCited implements AnswerEvent
{
    /**
     * @param  list<CitedSource>  $sources  Dans l'ordre des numéros de citation.
     */
    public function __construct(public array $sources) {}
}
