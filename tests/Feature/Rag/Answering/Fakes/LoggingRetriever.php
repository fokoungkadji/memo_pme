<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\ChunkMatch;
use Throwable;

final class LoggingRetriever implements ChunkRetriever
{
    public ?AnswerContext $received = null;

    /**
     * @param  list<ChunkMatch>  $matches
     */
    public function __construct(
        private readonly StepLog $log,
        private readonly array $matches = [],
        private readonly ?Throwable $failure = null,
    ) {}

    public function retrieve(AnswerContext $context): array
    {
        $this->log->record('retrieve');
        $this->received = $context;

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->matches;
    }
}
