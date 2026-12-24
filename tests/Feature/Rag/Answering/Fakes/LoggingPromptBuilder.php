<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\BasicPromptBuilder;
use App\Services\Rag\Answering\Contracts\PromptBuilder;

final class LoggingPromptBuilder implements PromptBuilder
{
    public ?AnswerContext $received = null;

    public function __construct(private readonly StepLog $log) {}

    public function build(AnswerContext $context): array
    {
        $this->log->record('prompt');
        $this->received = $context;

        return (new BasicPromptBuilder)->build($context);
    }
}
