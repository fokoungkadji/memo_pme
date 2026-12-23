<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Paramètres de pagination communs aux listes de l'API : `page` et `per_page`
 * (plafonné à `config('api.max_per_page')`). Les droits sont contrôlés par les
 * middlewares de la route (jeton, compte, droit du jeton).
 */
class PaginatedRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.(int) config('api.max_per_page')],
        ];
    }

    public function perPage(): int
    {
        return $this->integer('per_page', (int) config('api.per_page'));
    }
}
