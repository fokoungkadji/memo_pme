<?php

namespace Database\Factories;

use App\Models\Document;
use App\Models\DocumentChunk;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentChunk>
 */
class DocumentChunkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'user_id' => fn (array $attributes) => Document::query()->whereKey($attributes['document_id'])->value('user_id'),
            'position' => fake()->unique()->numberBetween(0, 1_000_000),
            'content' => fake()->paragraph(),
            'start_offset' => 0,
            'end_offset' => 0,
            'embedding_model' => (string) config('ai.embeddings.model', 'fake-embed'),
            'embedding' => array_map(
                fn (): float => fake()->randomFloat(4, -1, 1),
                range(1, (int) config('ai.embeddings.dim')),
            ),
        ];
    }
}
