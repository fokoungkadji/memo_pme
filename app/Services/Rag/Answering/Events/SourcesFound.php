<?php

namespace App\Services\Rag\Answering\Events;

use App\Services\Rag\ChunkMatch;

/**
 * Les morceaux transmis au modèle (ceux que le budget de tokens a gardés, dans l'ordre de leurs
 * numéros [1]…[n]), émis avant la génération : le chat peut montrer les sources pendant que le
 * modèle rédige (exigence de la tâche 18.1).
 */
final readonly class SourcesFound implements AnswerEvent
{
    /**
     * @param  list<ChunkMatch>  $matches
     */
    public function __construct(public array $matches) {}
}
