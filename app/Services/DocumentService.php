<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Events\DocumentUploaded;
use App\Jobs\ExtractDocumentText;
use App\Jobs\StartDocumentIndexing;
use App\Models\Document;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Stockage des documents : dépôt, suppression et accès au disque privé.
 *
 * Seul endroit qui connaît le disque (`config('documents.disk')`) : le dépôt, la
 * suppression d'un document, le téléchargement et la suppression d'un compte
 * passent tous par ici. Les droits sont contrôlés avant l'appel (DocumentPolicy).
 */
class DocumentService
{
    private const ORIGINAL_NAME_MAX_LENGTH = 255;

    public function __construct(private ActivityLogger $activityLogger) {}

    public function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(config('documents.disk'));

        return $disk;
    }

    /**
     * Enregistre le fichier sous un nom généré par le serveur, puis crée le document
     * de son propriétaire. Si la base refuse la ligne, le fichier est retiré.
     *
     * @param  DocumentType  $type  type reconnu à partir du contenu (DocumentTypeDetector)
     */
    public function store(User $owner, UploadedFile $file, DocumentType $type, string $title, ?string $description): Document
    {
        $path = Str::uuid()->toString().'.'.$type->value;

        if ($file->storeAs('', $path, ['disk' => config('documents.disk')]) === false) {
            throw new RuntimeException('Le fichier du document n’a pas pu être enregistré.');
        }

        try {
            $document = new Document([
                'title' => $title,
                'description' => $description,
                'original_name' => $this->cleanOriginalName($file->getClientOriginalName(), $type),
                'type' => $type,
            ]);
            $document->file_path = $path;
            $document->size_bytes = $file->getSize() ?: null;
            $owner->documents()->save($document);
        } catch (Throwable $exception) {
            $this->deleteFiles([$path]);

            throw $exception;
        }

        $this->activityLogger->record(ActivityAction::DocumentUpload, $owner, $document);
        DocumentUploaded::dispatch($document);

        return $document;
    }

    /**
     * Relance l'extraction du texte d'un document dont l'extraction a échoué.
     * La remise « en attente » est conditionnelle : deux clics simultanés ne lancent
     * qu'un job. Les droits sont contrôlés avant l'appel (DocumentPolicy, `update`).
     *
     * @return bool false si l'extraction n'était pas en échec, ou en échec pour une
     *              cause qu'une relance ne corrigerait pas (rien n'est relancé)
     */
    public function retryExtraction(Document $document): bool
    {
        if ($document->extraction_failure?->canBeRetried() === false) {
            return false;
        }

        $reset = Document::query()
            ->whereKey($document->getKey())
            ->where('extraction_status', ExtractionStatus::Failed->value)
            ->update([
                'extraction_status' => ExtractionStatus::Pending->value,
                'extraction_failure' => null,
            ]);

        if ($reset !== 1) {
            return false;
        }

        ExtractDocumentText::dispatch($document);

        return true;
    }

    /**
     * Relance l'indexation d'un document dont l'indexation a échoué (bouton
     * « Réessayer l'indexation »). Les morceaux déjà publiés restent en place
     * jusqu'au remplacement. Faux si le document n'est pas en échec d'indexation.
     */
    public function retryIndexing(Document $document): bool
    {
        // Le passage est réservé tout de suite : la page montre « en cours » sans attendre le worker.
        $run = (string) Str::uuid();

        $reset = Document::query()
            ->whereKey($document->getKey())
            ->where('extraction_status', ExtractionStatus::Completed->value)
            ->where('indexing_status', IndexingStatus::Failed->value)
            ->update([
                'indexing_status' => IndexingStatus::Processing->value,
                'indexing_failure' => null,
                'indexing_processed' => 0,
                'indexing_total' => null,
                'indexing_run' => $run,
            ]);

        if ($reset !== 1) {
            return false;
        }

        try {
            StartDocumentIndexing::dispatch($document->getKey(), $run);
        } catch (Throwable $exception) {
            // La file refuse le job : le document redevient « en échec », le bouton reste disponible.
            Document::query()->whereKey($document->getKey())->where('indexing_run', $run)->update([
                'indexing_status' => IndexingStatus::Failed->value,
                'indexing_failure' => ($document->indexing_failure ?? IndexingFailure::Unknown)->value,
                'indexing_run' => null,
            ]);
            report($exception);

            return false;
        }

        return true;
    }

    /**
     * Supprime le document (ses morceaux suivent par cascade en base), puis son fichier.
     * La base fait foi : si le disque est en panne, l'erreur est rapportée et le
     * fichier reste à nettoyer, mais le document a bien disparu pour l'utilisateur.
     *
     * Journal, avec le document en cible (et son titre) : `document.delete` quand le
     * propriétaire supprime son document, `admin.document_deleted` quand un
     * administrateur supprime le document d'un autre.
     *
     * @param  User  $actor  auteur de la suppression (le propriétaire ou un administrateur)
     */
    public function delete(Document $document, User $actor): void
    {
        $path = $document->file_path;
        $isOwner = $document->user_id === $actor->id;

        $document->delete();

        $this->deleteFiles([$path]);

        if ($isOwner) {
            $this->activityLogger->record(ActivityAction::DocumentDelete, $actor, $document);
        } else {
            $this->activityLogger->record(ActivityAction::AdminDocumentDeleted, $actor, $document);
        }
    }

    /**
     * Premières lignes du texte extrait, pour l'aperçu : seul le début du texte est lu
     * en base (SUBSTRING), jamais le texte entier. Les droits sont contrôlés avant l'appel.
     *
     * @return array{text: string, isTruncated: bool}|null null tant que le texte n'est pas prêt
     */
    public function preview(Document $document): ?array
    {
        if ($document->extraction_status !== ExtractionStatus::Completed) {
            return null;
        }

        $maxCharacters = (int) config('documents.extraction.preview_characters');
        $maxLines = (int) config('documents.extraction.preview_lines');

        $start = (string) Document::query()
            ->whereKey($document->getKey())
            ->toBase()
            ->selectRaw('SUBSTRING(extracted_text, 1, ?) AS preview', [$maxCharacters + 1])
            ->value('preview');

        $lines = explode("\n", mb_substr($start, 0, $maxCharacters));
        $isTruncated = mb_strlen($start) > $maxCharacters || count($lines) > $maxLines;

        return [
            'text' => rtrim(implode("\n", array_slice($lines, 0, $maxLines))),
            'isTruncated' => $isTruncated,
        ];
    }

    /**
     * Supprime des fichiers du disque des documents ; une panne est rapportée,
     * jamais propagée (la suppression en base a déjà eu lieu).
     *
     * @param  list<string>  $paths
     */
    public function deleteFiles(array $paths): void
    {
        if ($paths === []) {
            return;
        }

        try {
            $this->disk()->delete($paths);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Nom d'origine gardé comme simple métadonnée : sans chemin ni caractère de
     * contrôle, limité à la taille de la colonne.
     */
    public function cleanOriginalName(string $clientName, DocumentType $type): string
    {
        $name = basename(str_replace('\\', '/', $clientName));
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', $name));
        $name = mb_substr($name, -self::ORIGINAL_NAME_MAX_LENGTH);

        return $name !== '' ? $name : 'document.'.$type->value;
    }
}
