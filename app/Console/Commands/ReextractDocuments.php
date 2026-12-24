<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\QueuesDocumentsProgressively;
use App\Console\Commands\Concerns\SelectsDocuments;
use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Jobs\ExtractDocumentText;
use App\Models\Document;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Réextrait le texte de documents déjà extraits (extracteur amélioré : tableaux des PDF…), puis
 * les réindexe : la fin de l'extraction déclenche l'indexation (événement DocumentTextExtracted).
 * L'ancien texte et les anciens morceaux restent en place tant que le nouveau n'est pas prêt.
 */
#[Signature('documents:reextract {--document= : Numéro d’un document} {--user= : Numéro d’un compte} {--all : Tous les documents} {--type= : Seulement ce type de fichier (txt, pdf, docx)} {--dry-run : Affiche ce qui serait fait, sans rien écrire} {--concurrency=3 : Documents extraits en même temps} {--max-wait=900 : Secondes d’attente d’une place avant d’abandonner}')]
#[Description('Réextrait le texte de documents déjà extraits, puis les réindexe')]
class ReextractDocuments extends Command
{
    use QueuesDocumentsProgressively;
    use SelectsDocuments;

    public function handle(): int
    {
        $query = $this->selectDocuments();

        if ($query === null) {
            return self::INVALID;
        }

        $type = $this->option('type');

        if ($type !== null) {
            $documentType = DocumentType::tryFrom(strtolower((string) $type));

            if ($documentType === null) {
                $this->error('--type doit être txt, pdf ou docx.');

                return self::INVALID;
            }

            $query->where('type', $documentType->value);
        }

        $query->where('extraction_status', ExtractionStatus::Completed->value);

        return $this->queueProgressively(
            $query,
            fn (Document $document): bool => $this->queueExtraction($document),
            fn (): int => Document::query()
                ->whereIn('extraction_status', [ExtractionStatus::Pending->value, ExtractionStatus::Processing->value])
                ->count(),
            'réextraits',
        );
    }

    /**
     * Remise « en attente » conditionnelle : un document déjà repris par un autre lancement est ignoré.
     */
    private function queueExtraction(Document $document): bool
    {
        $reset = Document::query()
            ->whereKey($document->getKey())
            ->where('extraction_status', ExtractionStatus::Completed->value)
            ->update(['extraction_status' => ExtractionStatus::Pending->value]);

        if ($reset !== 1) {
            return false;
        }

        ExtractDocumentText::dispatch($document);

        return true;
    }
}
