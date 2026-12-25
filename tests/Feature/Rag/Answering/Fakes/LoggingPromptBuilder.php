<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\BuiltPrompt;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\RagPromptBuilder;

/**
 * Le vrai prompt (RagPromptBuilder), avec l'étape notée dans le journal des étapes. `$keep` simule un
 * budget de tokens dépassé : seuls les `$keep` premiers morceaux sont transmis.
 */
final class LoggingPromptBuilder implements PromptBuilder
{
    public ?AnswerContext $received = null;

    public function __construct(private readonly StepLog $log, private readonly ?int $keep = null) {}

    public function build(AnswerContext $context): BuiltPrompt
    {
        $this->log->record('prompt');
        $this->received = $context;
        $matches = $this->keep === null ? $context->matches : array_slice($context->matches, 0, $this->keep);

        return app(RagPromptBuilder::class)->build($context->withMatches($matches));
    }
}
