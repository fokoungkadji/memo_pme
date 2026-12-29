<?php

namespace Database\Factories;

use App\Models\AiPricing;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<AiPricing>
 */
class AiPricingFactory extends Factory
{
    /**
     * Les prix sont des entiers en micro-euros pour un million de tokens.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'model' => fake()->unique()->slug(2),
            'input_price_micros' => fake()->numberBetween(0, 5_000_000),
            'output_price_micros' => fake()->numberBetween(0, 15_000_000),
            'currency' => 'EUR',
            'effective_from' => Carbon::parse('2026-01-01', 'UTC'),
        ];
    }
}
