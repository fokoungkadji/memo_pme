<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Data\EmbeddingResult;
use App\Ai\Testing\FakeEmbeddingGenerator;
use Throwable;

final class LoggingEmbeddings implements EmbeddingGenerator
{
    public function __construct(
        private readonly StepLog $log,
        public readonly FakeEmbeddingGenerator $inner,
        private readonly ?Throwable $failure = null,
    ) {}

    public function embed(string $text): EmbeddingResult
    {
        $this->log->record('embed');

        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->inner->embed($text);
    }

    public function embedMany(array $texts): EmbeddingResult
    {
        $this->log->record('embed');

        return $this->inner->embedMany($texts);
    }
}
