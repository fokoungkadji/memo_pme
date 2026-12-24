<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Enums\ReservationStatus;
use App\Models\CreditReservation;

/**
 * Journal partagé par les faux de la chaîne de réponse : l'ordre des étapes, et pour
 * chacune, si une requête était déjà réservée à ce moment-là.
 */
final class StepLog
{
    /** @var list<string> */
    public array $steps = [];

    /** @var array<string, bool> */
    public array $reservedAt = [];

    public function record(string $step): void
    {
        $this->steps[] = $step;
        $this->reservedAt[$step] = CreditReservation::query()->where('status', ReservationStatus::Reserved->value)->exists();
    }
}
