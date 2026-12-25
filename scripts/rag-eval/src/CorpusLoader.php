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
use App\Support\DocumentDateDetector;
use Illuminate\Support\Facades\Artisan;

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
    public static function load(string $root, string $email, callable $say): User
    {
        Artisan::call('migrate:fresh', ['--force' => true]);
        $user = User::factory()->create(['email' => $email]);
        $extractor = app(TextExtractionService::class);
        $detector = new DocumentDateDetector;

        foreach (glob($root.'/demo/corpus/documents/*') ?: [] as $path) {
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

            $document = Document::factory()->for($user)->create(['title' => self::titleOf($root, $path, $text), 'type' => $type, 'original_name' => basename($path)]);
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

    /**
     * Titre qu'aurait saisi un utilisateur : celui de la source Markdown, sinon la première ligne du texte.
     */
    public static function titleOf(string $root, string $path, string $text): string
    {
        $source = $root.'/demo/corpus/sources/'.pathinfo($path, PATHINFO_FILENAME).'.md';

        if (is_file($source) && preg_match('/^title:\s*(.+)$/m', (string) file_get_contents($source), $found) === 1) {
            return trim($found[1]);
        }

        return mb_substr(trim(strtok($text, "\n") ?: basename($path)), 0, 120);
    }
}
