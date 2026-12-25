<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use Closure;
use Generator;

/**
 * Génération scriptée dont le test garde la main au milieu du flux (tâche 21.2) : il peut demander
 * l'arrêt, fermer l'onglet ou lever une erreur à l'instant voulu.
 *
 * - `whileWaiting` reçoit le rappel de la file d'attente avant le premier morceau (comme la vraie file) ;
 * - `afterChunk(index, call)` est appelée quand la lecture reprend après le morceau `index` (0 = premier),
 *   `call` étant le numéro de la génération (1 = première question, 2 = « Réessayer »…).
 */
final class CallbackAnswerGenerator implements AnswerGenerator
{
    public int $calls = 0;

    /**
     * @param  list<string>  $chunks
     * @param  (Closure(int, int): void)|null  $afterChunk
     * @param  (Closure(Closure): void)|null  $whileWaiting
     */
    public function __construct(
        private readonly array $chunks = ['Réponse', ' utile.'],
        private readonly ?Closure $afterChunk = null,
        private readonly ?Closure $whileWaiting = null,
    ) {}

    public function generate(AnswerContext $context, ?Closure $onWaiting = null): Generator
    {
        $this->calls++;

        if ($this->whileWaiting !== null && $onWaiting !== null) {
            ($this->whileWaiting)($onWaiting);
        }

        return $this->chunks($this->calls);
    }

    /**
     * @return Generator<int, TextChunk, mixed, GenerationResult>
     */
    private function chunks(int $call): Generator
    {
        foreach ($this->chunks as $index => $text) {
            yield new TextChunk($text);

            if ($this->afterChunk !== null) {
                ($this->afterChunk)($index, $call);
            }
        }

        return new GenerationResult(implode('', $this->chunks), 'callback', 10, count($this->chunks), 0);
    }
}
