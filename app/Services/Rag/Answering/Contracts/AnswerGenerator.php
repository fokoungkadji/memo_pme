<?php

namespace App\Services\Rag\Answering\Contracts;

use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Services\Rag\Answering\AnswerContext;
use Closure;
use Generator;

/**
 * Génère la réponse en flux à partir de `$context->prompt`. Aujourd'hui :
 * StreamingAnswerGenerator (file d'attente + modèle, sans enregistrement) ; tâche 20.4 :
 * enregistrement de la réponse, des sources et du coût.
 *
 * Les erreurs d'attente (file pleine, attente trop longue) sont levées dès l'appel ; celles du
 * modèle, pendant la lecture. Arrêter la lecture (`break`) doit libérer la place dans la file.
 */
interface AnswerGenerator
{
    /**
     * @param  (Closure(int): void)|null  $onWaiting  Reçoit la position dans la file pendant l'attente,
     *                                                puis 1 quand le tour arrive, juste avant l'envoi au modèle.
     * @return Generator<int, TextChunk, mixed, GenerationResult>
     */
    public function generate(AnswerContext $context, ?Closure $onWaiting = null): Generator;
}
