<?php

namespace App\Services\Rag\Answering\Events;

/**
 * La question est enregistrée (tâche 20.4), première étape du flux : le chat connaît tout de
 * suite la conversation (adresse de la page, suite de l'échange) avant que la réponse commence.
 */
final readonly class QuestionSaved implements AnswerEvent
{
    public function __construct(
        public int $conversationId,
        public int $questionMessageId,
    ) {}
}
