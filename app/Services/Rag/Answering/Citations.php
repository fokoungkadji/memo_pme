<?php

namespace App\Services\Rag\Answering;

/**
 * Ce que CitationParser a lu dans une réponse du modèle (tâche 20.4).
 */
final readonly class Citations
{
    /**
     * @param  list<int>  $numbers  Numéros d'extraits réellement cités, dans l'ordre de leur première apparition, sans doublon.
     * @param  int  $invalidCount  Citations qui ne correspondent à aucun extrait envoyé (ignorées, seulement comptées).
     */
    public function __construct(
        public array $numbers,
        public int $invalidCount,
    ) {}
}
