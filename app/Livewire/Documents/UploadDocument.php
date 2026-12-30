<?php

namespace App\Livewire\Documents;

use App\Livewire\Concerns\LimitsAttempts;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use App\Support\DocumentTypeDetector;
use App\Support\DocumentUploadRules;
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
     * Message du dernier fichier refusé (format, contenu, envoi en échec) : le fichier est alors
     * abandonné, et un envoi du formulaire sans nouveau fichier redonne ce message plutôt que
     * « Le champ fichier est obligatoire. », qui laisserait croire qu'aucun fichier n'a été choisi.
     */
    #[Locked]
    public ?string $refusedFileMessage = null;

    /**
     * Un autre fichier remplace le précédent : son envoi temporaire est effacé, et les erreurs
     * de la tentative précédente (fichier refusé, titre manquant) disparaissent, le titre étant
     * reproposé à partir du nom du nouveau fichier.
     */
    public function updatingFile(): void
    {
        $this->resetErrorBag(['file', 'title']);
        $this->refusedFileMessage = null;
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
            $this->refuseFile($exception->errors()['file'][0] ?? null);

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
        $this->refuseFile(__('documents.upload_failed', ['max' => $this->maxSizeMegabytes()]));

        throw ValidationException::withMessages(['file' => $this->refusedFileMessage]);
    }

    public function save(DocumentService $documents, DocumentTypeDetector $detector): void
    {
        $this->authorize('create', Document::class);
        $this->saved = false;

        $user = $this->currentUser();
        $limits = [DocumentUploadRules::limit($user)];
        $this->throwIfTooManyAttempts($limits, 'file');

        $this->title = trim($this->title);
        $this->description = trim($this->description);

        try {
            $this->validate($this->rules());
        } catch (ValidationException $exception) {
            throw $this->keepingTheRefusalMessage($exception);
        }

        /** @var TemporaryUploadedFile $file */
        $file = $this->file;
        $type = $detector->detect($file->getRealPath());

        if ($type === null) {
            $this->refuseFile(__('documents.invalid_type'));
            $this->addError('file', __('documents.invalid_type'));

            return;
        }

        $this->hitLimits($limits);
        $documents->store($user, $file, $type, $this->title, $this->description !== '' ? $this->description : null);
        $this->discardFile();

        $this->reset('title', 'description', 'suggestedTitle', 'refusedFileMessage');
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
        return DocumentUploadRules::rules();
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return DocumentUploadRules::messages();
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

    /**
     * Fichier refusé : il est abandonné, son message est gardé pour un envoi sans nouveau
     * fichier, et le champ du navigateur oublie son nom (`file-input-reset`, écouté par
     * Alpine.data('fileInput')). Le fichier arrive et repart dans la même requête : le
     * navigateur ne voit pas la propriété changer, il faut donc le lui dire. Le champ vidé
     * permet aussi de choisir à nouveau le même fichier, une fois corrigé.
     */
    private function refuseFile(?string $message): void
    {
        $this->discardFile();
        $this->refusedFileMessage = $message;
        $this->dispatch('file-input-reset', model: 'file');
    }

    /**
     * Sans fichier accepté, le titre n'est pas réclamé en plus (il est proposé d'après le fichier),
     * et après un refus l'erreur du champ reste celle du refus.
     */
    private function keepingTheRefusalMessage(ValidationException $exception): ValidationException
    {
        if ($this->file !== null) {
            return $exception;
        }

        // Retiré du validateur lui-même : les règles en échec du fichier restent connues.
        if ($this->title === '') {
            $exception->validator->errors()->forget('title');
        }

        if ($this->refusedFileMessage === null) {
            return $exception;
        }

        return ValidationException::withMessages(['file' => $this->refusedFileMessage] + $exception->validator->errors()->toArray());
    }

    private function titleFromFileName(string $fileName): string
    {
        $name = basename(str_replace('\\', '/', $fileName));
        $title = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', pathinfo($name, PATHINFO_FILENAME)));

        return mb_substr($title, 0, 255);
    }

    private function maxSizeMegabytes(): float
    {
        return DocumentUploadRules::maxSizeMegabytes();
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
