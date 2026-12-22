<?php

namespace App\Livewire\Documents;

use App\Enums\DocumentType;
use App\Livewire\Concerns\LimitsAttempts;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use App\Support\DocumentTypeDetector;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Formulaire de dépôt d'un document (TXT, PDF ou DOCX).
 *
 * Le type est reconnu à partir du contenu du fichier et doit correspondre à son
 * extension ; le fichier est enregistré sous un nom généré par le serveur.
 */
class UploadDocument extends Component
{
    use LimitsAttempts;
    use WithFileUploads {
        _uploadErrored as private rejectTemporaryUpload;
    }

    private const UPLOAD_LIMIT_DECAY_SECONDS = 3600;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public string $title = '';

    public string $description = '';

    /**
     * Titre proposé à partir du nom du dernier fichier choisi : remplacé si l'utilisateur
     * change de fichier sans avoir modifié le titre, gardé sinon.
     */
    #[Locked]
    public string $suggestedTitle = '';

    #[Locked]
    public bool $saved = false;

    /**
     * Un autre fichier remplace le précédent : l'envoi temporaire du précédent est effacé.
     */
    public function updatingFile(): void
    {
        // Les erreurs d'une tentative précédente (fichier refusé, titre manquant) ne
        // concernent plus le nouveau fichier : le titre est reproposé à partir de son nom.
        $this->resetErrorBag(['file', 'title']);
        $this->discardFile();
    }

    /**
     * Fichier choisi : vérifié tout de suite (l'utilisateur voit l'erreur avant
     * d'envoyer le formulaire) et titre prérempli avec le nom du fichier.
     */
    public function updatedFile(): void
    {
        $this->saved = false;

        try {
            $this->validateOnly('file', $this->rules());
        } catch (ValidationException $exception) {
            $this->discardFile();

            throw $exception;
        }

        if (! $this->file instanceof TemporaryUploadedFile) {
            return;
        }

        $suggestion = $this->titleFromFileName($this->file->getClientOriginalName());

        if (trim($this->title) === '' || $this->title === $this->suggestedTitle) {
            $this->title = $suggestion;
        }

        $this->suggestedTitle = $suggestion;
    }

    /**
     * Envoi temporaire refusé par Livewire (règle de taille), par PHP (upload_max_filesize)
     * ou par la limite d'envois (429). Le navigateur ne transmet pas le code d'erreur : le
     * message couvre la taille et la limite, sans le nom technique du champ.
     *
     * @param  string  $name
     * @param  string|null  $errorsInJson
     * @param  bool  $isMultiple
     */
    public function _uploadErrored($name, $errorsInJson, $isMultiple): void
    {
        if ($name !== 'file') {
            $this->rejectTemporaryUpload($name, $errorsInJson, $isMultiple);

            return;
        }

        $this->dispatch('upload:errored', name: $name)->self();
        $this->saved = false;

        // Un fichier valide choisi avant ne doit pas partir à la place de celui qui vient d'échouer.
        $this->discardFile();

        throw ValidationException::withMessages([
            'file' => __('documents.upload_failed', ['max' => $this->maxSizeMegabytes()]),
        ]);
    }

    public function save(DocumentService $documents, DocumentTypeDetector $detector): void
    {
        $this->authorize('create', Document::class);
        $this->saved = false;

        $user = $this->currentUser();
        $limits = [[
            'key' => 'document-upload|'.$user->id,
            'max' => (int) config('documents.uploads_per_hour'),
            'decay' => self::UPLOAD_LIMIT_DECAY_SECONDS,
        ]];
        $this->throwIfTooManyAttempts($limits, 'file');

        $this->title = trim($this->title);
        $this->description = trim($this->description);
        $this->validate($this->rules());

        /** @var TemporaryUploadedFile $file */
        $file = $this->file;
        $type = $detector->detect($file->getRealPath());

        if ($type === null) {
            $this->discardFile();
            $this->addError('file', __('documents.invalid_type'));

            return;
        }

        $this->hitLimits($limits);
        $documents->store($user, $file, $type, $this->title, $this->description !== '' ? $this->description : null);
        $this->discardFile();

        $this->reset('title', 'description', 'suggestedTitle');
        $this->saved = true;
        $this->dispatch('document-uploaded');
    }

    public function render(): View
    {
        return view('livewire.documents.upload-document', [
            'maxSizeMegabytes' => $this->maxSizeMegabytes(),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.(int) config('documents.max_size_kb'), $this->contentMatchesExtension(...)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:'.(int) config('documents.description_max_length')],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'file.max' => __('documents.too_large', ['max' => $this->maxSizeMegabytes()]),
        ];
    }

    /**
     * Le contenu doit être un TXT, un PDF ou un DOCX, et l'extension doit
     * correspondre : un fichier texte renommé en `.pdf` est refusé.
     *
     * @param  Closure(string): void  $fail
     */
    private function contentMatchesExtension(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof TemporaryUploadedFile) {
            return;
        }

        $allowedExtensions = array_map(fn (DocumentType $type): string => $type->value, DocumentType::cases());

        if (! in_array(strtolower($value->getClientOriginalExtension()), $allowedExtensions, true)) {
            $fail(__('documents.format_not_allowed'));

            return;
        }

        $type = app(DocumentTypeDetector::class)->detect($value->getRealPath());

        if ($type === null) {
            $fail(__('documents.invalid_type'));

            return;
        }

        if (strtolower($value->getClientOriginalExtension()) !== $type->value) {
            $fail(__('documents.extension_mismatch', ['type' => strtoupper($type->value)]));
        }
    }

    /**
     * Efface l'envoi temporaire de Livewire (gardé sinon 24 heures) : une copie du
     * document ne doit pas survivre à son dépôt, à son refus ou à sa suppression.
     */
    private function discardFile(): void
    {
        if ($this->file instanceof TemporaryUploadedFile) {
            try {
                $this->file->delete();
                // Fichier de métadonnées écrit à côté par Livewire (nom d'origine, taille) : delete() le laisse.
                FileUploadConfiguration::storage()->delete(FileUploadConfiguration::path($this->file->getFilename().'.json', false));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $this->reset('file');
    }

    private function titleFromFileName(string $fileName): string
    {
        $name = basename(str_replace('\\', '/', $fileName));
        $title = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', pathinfo($name, PATHINFO_FILENAME)));

        return mb_substr($title, 0, 255);
    }

    private function maxSizeMegabytes(): float
    {
        return round((int) config('documents.max_size_kb') / 1024, 1);
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
