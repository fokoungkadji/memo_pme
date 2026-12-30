<?php

namespace App\Services\Rag\Answering\Events;

/**
 * Un morceau reçu mais retenu : il pourrait encore être le début de la phrase « je ne trouve pas ».
 * Rien à afficher ; l’événement laisse à la page la possibilité de voir un arrêt demandé.
 */
final readonly class TextHeld implements AnswerEvent {}
