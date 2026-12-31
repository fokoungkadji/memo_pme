<?php

namespace App\Services\Rag\Answering;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\GenerationOptions;
use App\Ai\Queue\GenerationQueue;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use Closure;
use Generator;

/**
 * Génération en flux, une question à la fois (GenerationQueue, OLLAMA_NUM_PARALLEL=1) : la
 * place dans la file reste prise jusqu'à la fin de la lecture ou l'abandon du flux.
 * N'enregistre rien : la réponse, les sources et le coût sont écrits par AnswerRecorder, que
 * AskQuestion appelle à la fin du flux.
 */
class StreamingAnswerGenerator implements AnswerGenerator
{
    public function __construct(
        private readonly TextGenerator $generator,
        private readonly GenerationQueue $queue,
    ) {}

    public function generate(AnswerContext $context, ?Closure $onWaiting = null): Generator
    {
        return $this->queue->run(
            function () use ($context, $onWaiting): Generator {
                // Tour arrivé (position 1), annoncé AVANT l'envoi : le silence jusqu'au premier
                // mot commence ici. Le flux n'est créé (requête envoyée) qu'une fois le tour venu.
                $onWaiting?->__invoke(1);

                return $this->generator->stream($context->prompt, GenerationOptions::fromConfig()->withStop($context->stopSequences));
            },
            $context->user->id,
            $onWaiting,
        );
    }
}
