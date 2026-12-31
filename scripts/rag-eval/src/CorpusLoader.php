<?php

declare(strict_types=1);

namespace Scripts\RagEval;

use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Models\User;
use App\Services\Rag\IndexingDispatcher;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\TextExtractionService;
use App\Support\DemoCorpus;
use App\Support\DocumentDateDetector;
use Illuminate\Support\Facades\Artisan;
use InvalidArgumentException;

/**
 * Dépose et indexe le corpus de démonstration pour un compte de banc neuf, dans la base de banc
 * (vidée par migrate:fresh) : vrais extracteurs, vraie date trouvée dans le texte, vraie indexation
 * (file « sync » : dans ce processus). Utilisé par prompt-eval.php et e2e-eval.php.
 */
final class CorpusLoader
{
    /**
     * @param  callable(string): void  $say
     */
    public static function load(string $corpus, string $email, callable $say): User
    {
        $paths = glob($corpus.'/documents/*') ?: [];

        if ($paths === []) {
            throw new InvalidArgumentException("Aucun document dans {$corpus}/documents.");
        }

        if (! is_dir($corpus.'/sources')) {
            $say('  pas de dossier sources/ : les titres viennent de la première ligne du texte.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        $user = User::factory()->create(['email' => $email]);
        $extractor = app(TextExtractionService::class);
        $detector = new DocumentDateDetector;

        foreach ($paths as $path) {
            $type = DocumentType::tryFrom(pathinfo($path, PATHINFO_EXTENSION));

            try {
                $text = $type === null ? null : $extractor->extract($type, $path)->text;
            } catch (ExtractionException) {
                $text = null;
            }

            if ($text === null) {
                $say('  non lisible : '.basename($path));

                continue;
            }

            $document = Document::factory()->for($user)->create(['title' => DemoCorpus::titleOf($corpus, $path, $text), 'type' => $type, 'original_name' => basename($path)]);
            $document->forceFill([
                'extracted_text' => $text,
                'extraction_status' => ExtractionStatus::Completed->value,
                'extracted_at' => now(),
                'detected_date' => $detector->detect($text)?->toDateString(),
                'indexing_status' => IndexingStatus::Pending->value,
                'indexed_at' => null,
            ])->save();
            app(IndexingDispatcher::class)->start($document->refresh(), [IndexingStatus::Pending]);
        }

        $say('Corpus indexé : '.Document::query()->whereNotNull('indexed_at')->count().' documents.');

        return $user;
    }
}
