<?php

namespace App\Ai\Queue;

/**
 * Une place dans la file d'attente des questions. Plus le numéro est petit, plus la
 * question est arrivée tôt.
 */
final readonly class GenerationTicket
{
    public function __construct(public int $id) {}
}
