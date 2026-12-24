<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use Closure;
use Generator;
use Throwable;

/**
 * Génération scriptée : les morceaux donnés, puis éventuellement une erreur, levée
 * avant tout morceau (`failBefore`) ou après le n-ième (`failAfterChunk`).
 */
final class ScriptedAnswerGenerator implements AnswerGenerator
{
    public ?AnswerContext $received = null;

    public bool $finished = false;

    /**
     * @param  list<string>  $chunks
     */
    public function __construct(
        private readonly StepLog $log,
        private readonly array $chunks = ['Réponse', ' utile.'],
        private readonly ?Throwable $failBefore = null,
        private readonly ?int $failAfterChunk = null,
        private readonly ?Throwable $failure = null,
    ) {}

    public function generate(AnswerContext $context, ?Closure $onWaiting = null): Generator
    {
        $this->log->record('generate');
        $this->received = $context;

        if ($this->failBefore !== null) {
            throw $this->failBefore;
        }

        if ($onWaiting !== null) {
            $onWaiting(1);
        }

        return $this->chunks();
    }

    /**
     * @return Generator<int, TextChunk, mixed, GenerationResult>
     */
    private function chunks(): Generator
    {
        foreach ($this->chunks as $index => $text) {
            yield new TextChunk($text);

            if ($this->failAfterChunk === $index + 1 && $this->failure !== null) {
                throw $this->failure;
            }
        }

        $this->finished = true;

        return new GenerationResult(implode('', $this->chunks), 'scripted', 10, count($this->chunks), 0);
    }
}
