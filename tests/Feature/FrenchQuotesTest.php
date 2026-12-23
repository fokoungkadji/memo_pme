<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Typographie française : une espace insécable (U+00A0) à l'intérieur des guillemets « »,
 * sinon le guillemet fermant peut se retrouver seul en début de ligne. Vérifié dans tout le
 * texte de l'application : pages, emails, PDF (resources/views), traductions, JavaScript et code PHP.
 */
class FrenchQuotesTest extends TestCase
{
    private const array SOURCES = ['resources/views', 'resources/js', 'lang', 'app'];

    public function test_french_quotes_hold_their_text_with_non_breaking_spaces(): void
    {
        $offenders = [];

        foreach (self::SOURCES as $directory) {
            foreach (File::allFiles(base_path($directory)) as $file) {
                foreach (explode("\n", $file->getContents()) as $number => $line) {
                    if (preg_match('/«[ \t]|«$|[ \t]»|^\s*»/u', $line) === 1) {
                        $offenders[] = $directory.'/'.$file->getRelativePathname().':'.($number + 1).'  '.Str::limit(trim($line), 90);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, "Guillemets avec une espace ordinaire :\n".implode("\n", $offenders));
    }

    public function test_the_deletion_question_keeps_the_closing_quote_with_the_title(): void
    {
        $view = File::get(resource_path('views/livewire/documents/show-document.blade.php'));

        $this->assertStringContainsString("«\u{00A0}{{ \$document->title }}\u{00A0}»", $view);
    }
}
