<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Document;
use Illuminate\Http\Request;

/**
 * Document vu par l'API. Jamais : `file_path` (chemin sur le serveur), `user_id`,
 * `extracted_text` (le texte entier). Dates en ISO 8601, UTC ; `document_date` est un jour (AAAA-MM-JJ).
 *
 * @mixin Document
 */
class DocumentResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type->value,
            'original_name' => $this->original_name,
            'size_bytes' => $this->size_bytes,
            // Lecture seule : saisie sur le site, sinon trouvée dans le texte, sinon jour du dépôt.
            'document_date' => $this->documentDateResource(),
            'extraction' => [
                'status' => $this->extraction_status->value,
                'failure' => $this->extraction_failure?->value,
                'word_count' => $this->word_count,
                'extracted_at' => $this->extracted_at?->toIso8601ZuluString(),
            ],
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @return array{date: string, source: string}|null
     */
    private function documentDateResource(): ?array
    {
        $documentDate = $this->resource->documentDate();

        return $documentDate === null ? null : ['date' => $documentDate->date->toDateString(), 'source' => $documentDate->source->value];
    }
}
