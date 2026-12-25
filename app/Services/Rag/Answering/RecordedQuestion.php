<?php

namespace App\Services\Rag\Answering;

use App\Models\Conversation;
use App\Models\Message;

/**
 * Ce que AnswerRecorder a écrit au début d'une question (tâche 20.4) : la conversation (nouvelle
 * ou reprise) et le message de l'utilisateur.
 */
final readonly class RecordedQuestion
{
    public function __construct(
        public Conversation $conversation,
        public Message $message,
    ) {}
}
