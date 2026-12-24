<?php

namespace App\Services\Rag\Answering;

use App\Enums\AnswerOutcome;
use App\Enums\ReservationPhase;

/**
 * État interne d'une réponse en cours, partagé entre le flux et la fonction d'arrêt de PHP :
 * le texte déjà reçu, l'issue si elle est connue, si la requête a déjà été réglée, et le
 * dernier signe de vie donné (phase et heure, en secondes).
 * Mutable volontairement (deux lecteurs du même état) ; ne sort jamais d'AskQuestion.
 *
 * @internal
 */
final class AnswerProgress
{
    public string $receivedText = '';

    public ?AnswerOutcome $outcome = null;

    public bool $settled = false;

    public ReservationPhase $phase = ReservationPhase::Searching;

    public int $lastSignOfLife = 0;
}
