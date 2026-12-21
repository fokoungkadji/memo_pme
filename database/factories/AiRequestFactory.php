<?php

namespace Database\Factories;

use App\Models\AiRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiRequest>
 */
class AiRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'model' => 'llama3.2',
            'input_tokens' => fake()->numberBetween(100, 4000),
            'output_tokens' => fake()->numberBetween(50, 1000),
            'estimated_cost' => fake()->randomFloat(6, 0, 0.05),
            'currency' => 'EUR',
        ];
    }
}
