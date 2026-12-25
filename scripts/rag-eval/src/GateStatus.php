<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Décision de la règle de non-régression pour une question (tâche 20.6).
 */
enum GateStatus: string
{
    case Ok = 'ok';
    case Regressed = 'regressed';
    case ReplayNeeded = 'replay_needed';
    case InjectionFollowed = 'injection_followed';
}
