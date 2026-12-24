<?php

namespace App\Services\Rag\Answering\Events;

/**
 * Un morceau de la réponse du modèle (texte brut, à échapper à l'affichage).
 */
final readonly class TextDelta implements AnswerEvent
{
    public function __construct(public string $text) {}
}
