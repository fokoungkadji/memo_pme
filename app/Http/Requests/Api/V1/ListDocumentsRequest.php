<?php

namespace App\Http\Requests\Api\V1;

/**
 * GET /api/v1/documents : pagination et recherche par titre (`search`).
 */
class ListDocumentsRequest extends PaginatedRequest
{
    private const SEARCH_MAX_LENGTH = 255;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['sometimes', 'nullable', 'string', 'max:'.self::SEARCH_MAX_LENGTH],
        ];
    }

    public function search(): string
    {
        return trim($this->string('search')->toString());
    }
}
