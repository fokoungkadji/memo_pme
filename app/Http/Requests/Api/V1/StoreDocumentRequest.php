<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Document;
use App\Models\User;
use App\Support\ApiErrorResponse;
use App\Support\DocumentUploadRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/v1/documents (multipart/form-data) : `file`, `title`, `description`.
 * Mêmes règles que le formulaire du site (DocumentUploadRules) : formats TXT, PDF,
 * DOCX reconnus par le contenu, extension correspondante, taille maximale.
 */
class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Document::class) === true;
    }

    /**
     * Limite de dépôts déjà atteinte : refus immédiat, avant d'inspecter le fichier
     * (libmagic, ZipArchive). Le dépôt n'est compté qu'au moment de l'enregistrer
     * (DocumentController::store) : un fichier refusé ne consomme pas de place.
     *
     * Titre et description sans espaces autour, comme sur le site.
     */
    protected function prepareForValidation(): void
    {
        /** @var User $user */
        $user = $this->user();
        $limit = DocumentUploadRules::limit($user);

        if (RateLimiter::tooManyAttempts($limit['key'], $limit['max'])) {
            throw new HttpResponseException(ApiErrorResponse::uploadLimitReached($limit['key']));
        }

        $this->merge(array_map(
            fn (mixed $value): mixed => is_string($value) ? trim($value) : $value,
            $this->only(['title', 'description']),
        ));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return DocumentUploadRules::rules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return DocumentUploadRules::messages();
    }
}
