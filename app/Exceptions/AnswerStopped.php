<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * L'utilisateur a arrêté la réponse (bouton « Arrêter », page fermée, connexion perdue).
 *
 * Elle est levée DANS la chaîne de réponse : par le rappel de la file d'attente (arrêt pendant
 * l'attente) ou par `Generator::throw()` (arrêt pendant la lecture). `AskQuestion` la traite comme
 * un arrêt, jamais comme une erreur : issue `StoppedBeforeText` / `StoppedAfterText`, requête
 * rendue ou gardée selon que des mots ont été diffusés, place de la file libérée.
 *
 * `$beforeFirstText` : l'arrêt a été demandé AVANT l'arrivée du premier morceau de texte. Ce morceau, déjà
 * reçu par la chaîne mais jamais montré, est écarté : la réponse est un arrêt sans texte (requête rendue).
 */
class AnswerStopped extends RuntimeException
{
    public function __construct(public readonly bool $beforeFirstText = false)
    {
        parent::__construct('Réponse arrêtée par l’utilisateur.');
    }
}
