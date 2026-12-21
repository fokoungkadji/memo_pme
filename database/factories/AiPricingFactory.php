<?php

namespace Database\Factories;

use App\Models\AiPricing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiPricing>
 */
class AiPricingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'model' => fake()->unique()->slug(2),
            'input_price_per_million' => fake()->randomFloat(6, 0, 5),
            'output_price_per_million' => fake()->randomFloat(6, 0, 15),
            'currency' => 'EUR',
        ];
    }
}
