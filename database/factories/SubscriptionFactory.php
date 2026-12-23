<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => SubscriptionStatus::Active,
            'requests_per_period' => 300,
            'requests_left' => 300,
            'started_at' => now()->subDays(5),
            'current_period_ends_at' => now()->addDays(25),
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => SubscriptionStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => SubscriptionStatus::Expired,
            'started_at' => now()->subMonths(2),
            'current_period_ends_at' => now()->subDay(),
        ]);
    }

    /**
     * Période terminée mais statut encore « actif » : le renouvellement doit la traiter.
     */
    public function due(): static
    {
        return $this->state(fn (): array => [
            'started_at' => now()->subMonth()->subDay(),
            'current_period_ends_at' => now()->subMinute(),
        ]);
    }
}
