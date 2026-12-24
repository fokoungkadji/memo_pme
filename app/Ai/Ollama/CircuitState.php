<?php

namespace App\Ai\Ollama;

/**
 * État lu d'un disjoncteur : fermé (les appels passent), ouvert (refusés d'avance) ou
 * en essai (le délai d'ouverture est passé mais les pannes comptent encore : le prochain
 * appel sert d'essai).
 */
enum CircuitState: string
{
    case Closed = 'closed';
    case Open = 'open';
    case Trial = 'trial';
}
