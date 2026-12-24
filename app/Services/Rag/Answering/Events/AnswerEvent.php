<?php

namespace App\Services\Rag\Answering\Events;

/**
 * Événement émis pendant le flux d'une réponse (AskQuestion::stream()) : ce que le chat
 * de la tâche 21 affiche au fil de l'eau (étape, sources, texte).
 */
interface AnswerEvent {}
