<?php

namespace App\Services\Rag\Answering\Events;

use App\Enums\AnswerStage;

final readonly class StageReached implements AnswerEvent
{
    public function __construct(public AnswerStage $stage) {}
}
