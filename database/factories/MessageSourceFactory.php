<?php

namespace Database\Factories;

use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\MessageSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MessageSource>
 */
class MessageSourceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'message_id' => Message::factory()->assistant(),
            'document_chunk_id' => null,
            'document_id' => null,
            'document_title' => fake()->words(3, true),
            'citation_number' => 1,
            'cited' => true,
            'start_offset' => 0,
            'end_offset' => 100,
            'score' => 0.2,
        ];
    }

    /**
     * La source pointe vers un morceau existant (et son document).
     */
    public function forChunk(DocumentChunk $chunk): static
    {
        return $this->state(fn (array $attributes) => [
            'document_chunk_id' => $chunk->id,
            'document_id' => $chunk->document_id,
            'start_offset' => $chunk->start_offset,
            'end_offset' => $chunk->end_offset,
        ]);
    }
}
