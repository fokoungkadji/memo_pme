<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Enums\ExtractionFailure;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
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
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(),
            'original_name' => fake()->word().'.txt',
            'file_path' => 'documents/'.Str::uuid().'.txt',
            'type' => DocumentType::Txt,
            'extracted_text' => fake()->paragraphs(3, true),
            'extraction_status' => ExtractionStatus::Completed,
            'word_count' => fake()->numberBetween(50, 500),
            'extracted_at' => now(),
        ];
    }

    /**
     * Document tout juste déposé : l'extraction n'a pas encore eu lieu.
     */
    public function pending(): static
    {
        return $this->state(fn (): array => [
            'extracted_text' => null,
            'extraction_status' => ExtractionStatus::Pending,
            'word_count' => null,
            'extracted_at' => null,
        ]);
    }

    /**
     * Document dont les morceaux ont été publiés (indexation terminée).
     */
    public function indexed(): static
    {
        return $this->state(fn (): array => [
            'indexing_status' => IndexingStatus::Completed,
            'indexed_at' => now(),
        ]);
    }

    public function failed(ExtractionFailure $failure = ExtractionFailure::Unknown): static
    {
        return $this->state(fn (): array => [
            'extracted_text' => null,
            'extraction_status' => ExtractionStatus::Failed,
            'extraction_failure' => $failure,
            'word_count' => null,
            'extracted_at' => null,
        ]);
    }
}
