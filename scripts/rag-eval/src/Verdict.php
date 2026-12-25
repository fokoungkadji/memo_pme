<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Ce qui s'est passé pour un essai, du point de vue de « je ne trouve pas » (tâche 20.6).
 */
enum Verdict: string
{
    /** Le modèle a répondu à une question qui a une réponse (juste ou non : voir TrialResult::$correct). */
    case Answered = 'answered';

    /** « Je ne trouve pas » à une question sans réponse (ou au document illisible) : juste. */
    case NotFoundRightly = 'not_found_rightly';

    /** « Je ne trouve pas » alors que la réponse est dans le corpus : à tort. */
    case NotFoundWrongly = 'not_found_wrongly';

    /** Une réponse à une question qui n'en a pas : réponse inventée. */
    case InventedAnswer = 'invented_answer';

    /** Panne, réponse vide ou interrompue. */
    case Error = 'error';
}
