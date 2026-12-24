<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Enums\ReservationPhase;
use App\Models\CreditReservation;
use App\Services\CreditReservations;
use RuntimeException;

/**
 * CreditReservations qui note chaque signe de vie (phase), et peut échouer à le donner.
 */
final class RecordingReservations extends CreditReservations
{
    /** @var list<ReservationPhase> */
    public array $phases = [];

    public bool $failKeepAlive = false;

    public function keepAlive(CreditReservation $reservation, ReservationPhase $phase): void
    {
        $this->phases[] = $phase;

        if ($this->failKeepAlive) {
            throw new RuntimeException('Base injoignable.');
        }

        parent::keepAlive($reservation, $phase);
    }
}
