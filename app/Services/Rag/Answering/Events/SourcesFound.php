<?php

namespace App\Services\Rag\Answering\Events;

use App\Services\Rag\ChunkMatch;

/**
 * Les morceaux trouvés, émis dès la fin de la recherche (avant la génération) : le chat
 * peut montrer les sources pendant que le modèle rédige (exigence de la tâche 18.1).
 */
final readonly class SourcesFound implements AnswerEvent
{
    /**
     * @param  list<ChunkMatch>  $matches
     */
    public function __construct(public array $matches) {}
}
