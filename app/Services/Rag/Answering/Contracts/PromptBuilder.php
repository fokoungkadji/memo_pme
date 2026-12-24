<?php

namespace App\Services\Rag\Answering\Contracts;

use App\Ai\Data\ChatMessage;
use App\Services\Rag\Answering\AnswerContext;

/**
 * Construit les messages envoyés au modèle à partir de la question et des morceaux trouvés
 * (jamais un document entier). Aujourd'hui : BasicPromptBuilder (provisoire) ; tâche 20.3 :
 * consigne complète, titre et date de chaque document.
 */
interface PromptBuilder
{
    /**
     * @return list<ChatMessage>
     */
    public function build(AnswerContext $context): array;
}
