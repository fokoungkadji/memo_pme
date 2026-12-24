<?php

namespace Database\Factories;

use App\Enums\CreditSource;
use App\Enums\ReservationPhase;
use App\Enums\ReservationStatus;
use App\Models\CreditReservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Une réservation créée par la factory ne consomme rien : pour un vrai solde,
 * passer par CreditReservations::reserve().
 *
 * @extends Factory<CreditReservation>
 */
class CreditReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'source' => CreditSource::Free,
            'status' => ReservationStatus::Reserved,
            'alive_until' => now()->addSeconds(ReservationPhase::Searching->blockSeconds()),
            'abandon_after' => now()->addSeconds(ReservationPhase::Searching->abandonSeconds()),
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (): array => ['status' => ReservationStatus::Confirmed, 'settled_at' => now()]);
    }

    public function refunded(): static
    {
        return $this->state(fn (): array => ['status' => ReservationStatus::Refunded, 'settled_at' => now()]);
    }
}
