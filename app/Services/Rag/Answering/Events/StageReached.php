<?php

namespace App\Services\Rag\Answering\Events;

use App\Enums\AnswerStage;

/** La réponse entre dans une nouvelle étape : le chat met à jour son indicateur d'étapes. */
final readonly class StageReached implements AnswerEvent
{
    public function __construct(public AnswerStage $stage) {}
}
