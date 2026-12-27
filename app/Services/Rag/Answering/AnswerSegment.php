<?php

namespace App\Services\Rag\Answering;

/**
 * Un morceau du texte d'une réponse affiché dans le chat (tâche 21.3) : du texte simple, ou le numéro
 * d'une citation `[n]` qui devient un lien vers sa source. Le texte n'est jamais du HTML : la vue
 * l'écrit par `{{ }}`.
 */
final readonly class AnswerSegment
{
    /**
     * @param  int|null  $sourceNumber  Numéro de la source visée, null pour du texte simple.
     */
    public function __construct(
        public string $text,
        public ?int $sourceNumber = null,
    ) {}
}
