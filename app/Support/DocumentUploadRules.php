<?php

namespace App\Support;

use App\Enums\DocumentType;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;

/**
 * Règles du dépôt d'un document, communes au site (Livewire UploadDocument) et à
 * l'API REST (StoreDocumentRequest) : mêmes formats, même contrôle du contenu, même
 * taille, même limite de dépôts par heure (compteur partagé).
 */
final class DocumentUploadRules
{
    private const UPLOAD_LIMIT_DECAY_SECONDS = 3600;

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.(int) config('documents.max_size_kb'), self::contentMatchesExtension(...)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.(int) config('documents.description_max_length')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'file.max' => __('documents.too_large', ['max' => self::maxSizeMegabytes()]),
        ];
    }

    /**
     * Limite de dépôts par heure d'un utilisateur, site et API confondus.
     *
     * @return array{key: string, max: int, decay: int}
     */
    public static function limit(User $user): array
    {
        return [
            'key' => 'document-upload|'.$user->id,
            'max' => (int) config('documents.uploads_per_hour'),
            'decay' => self::UPLOAD_LIMIT_DECAY_SECONDS,
        ];
    }

    public static function maxSizeMegabytes(): float
    {
        return round((int) config('documents.max_size_kb') / 1024, 1);
    }

    /**
     * Le contenu doit être un TXT, un PDF ou un DOCX, et l'extension doit
     * correspondre : un fichier texte renommé en `.pdf` est refusé.
     *
     * @param  Closure(string): void  $fail
     */
    private static function contentMatchesExtension(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return;
        }

        if ($value->getSize() === 0) {
            $fail(__('documents.empty_file'));

            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());
        $allowedExtensions = array_map(fn (DocumentType $type): string => $type->value, DocumentType::cases());

        if (! in_array($extension, $allowedExtensions, true)) {
            $fail(__('documents.format_not_allowed'));

            return;
        }

        $type = app(DocumentTypeDetector::class)->detect($value->getRealPath());

        if ($type === null) {
            $fail(__('documents.invalid_type'));

            return;
        }

        if ($extension !== $type->value) {
            $fail(__('documents.extension_mismatch', ['type' => strtoupper($type->value)]));
        }
    }
}
