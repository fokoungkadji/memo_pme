<?php

namespace App\Jobs;

use App\Enums\ExtractionFailure;
use App\Enums\ExtractionStatus;
use App\Events\DocumentTextExtracted;
use App\Models\Document;
use App\Services\DocumentService;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\TextExtractionService;
use App\Support\DocumentDateDetector;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Extrait le texte d'un document déposé, en arrière-plan (file `database`).
 *
 * Le job « réserve » d'abord le document (en attente → en cours) par une mise à
 * jour conditionnelle : un job en double (commande de relance, double clic) ne
 * trouve plus le document en attente et s'arrête. Un seul essai : une extraction
 * qui échoue échouera encore, l'utilisateur relance lui-même avec « Réessayer ».
 *
 * Échec prévu (PDF scanné, fichier corrompu…) : la cause est enregistrée et le
 * détail technique part dans le journal. Erreur imprévue ou délai dépassé : la file
 * appelle failed(), et le gestionnaire d'exceptions de Laravel la journalise.
 */
class ExtractDocumentText implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * Délai maximal en secondes (le worker doit avoir l'extension pcntl).
     */
    public int $timeout;

    public bool $failOnTimeout = true;

    /**
     * Document supprimé avant que le job ne tourne : rien à faire.
     */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Document $document)
    {
        $this->timeout = (int) config('documents.extraction.timeout_seconds');
    }

    public function handle(TextExtractionService $extractor, DocumentService $documents, DocumentDateDetector $dates): void
    {
        if (! $this->claim()) {
            return;
        }

        try {
            $extracted = $extractor->extract(
                $this->document->type,
                $documents->disk()->path($this->document->file_path),
            );
        } catch (ExtractionException $exception) {
            Log::warning('Extraction du texte impossible.', [
                'document_id' => $this->document->id,
                'failure' => $exception->failure->value,
                'error' => $exception->getMessage(),
            ]);
            $this->markFailed($exception->failure);

            return;
        }

        $attributes = [
            'extracted_text' => $extracted->text,
            'extraction_status' => ExtractionStatus::Completed->value,
            'extraction_failure' => null,
            'word_count' => $extracted->wordCount,
            'extracted_at' => now(),
            // Remplacée à chaque extraction ; la date saisie par l'utilisateur (user_date) n'est jamais touchée.
            'detected_date' => $dates->detect($extracted->text)?->toDateString(),
        ];

        // Aucune ligne modifiée : le document a été supprimé pendant l'extraction.
        if ($this->documentQuery()->where('extraction_status', ExtractionStatus::Processing->value)->update($attributes) === 1) {
            $this->document->forceFill($attributes)->syncOriginal();
            DocumentTextExtracted::dispatch($this->document);
        }
    }

    /**
     * Appelé par la file après une erreur imprévue, un délai dépassé, ou quand le
     * worker est mort pendant le seul essai (mémoire épuisée : erreur fatale que PHP
     * ne laisse pas attraper ; la file le constate en reprenant le job).
     */
    public function failed(?Throwable $exception): void
    {
        $this->markFailed(match (true) {
            $exception instanceof TimeoutExceededException => ExtractionFailure::Timeout,
            $exception instanceof MaxAttemptsExceededException => ExtractionFailure::ResourceLimit,
            default => ExtractionFailure::Unknown,
        });
    }

    /**
     * Passe le document « en cours » s'il est encore « en attente ».
     */
    private function claim(): bool
    {
        return $this->documentQuery()
            ->where('extraction_status', ExtractionStatus::Pending->value)
            ->update([
                'extraction_status' => ExtractionStatus::Processing->value,
                'extraction_failure' => null,
            ]) === 1;
    }

    private function markFailed(ExtractionFailure $failure): void
    {
        $this->documentQuery()->update([
            'extraction_status' => ExtractionStatus::Failed->value,
            'extraction_failure' => $failure->value,
        ]);
    }

    /**
     * @return Builder<Document>
     */
    private function documentQuery(): Builder
    {
        return Document::query()->whereKey($this->document->getKey());
    }
}
