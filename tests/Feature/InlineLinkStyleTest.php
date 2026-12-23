<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Un lien placé dans une phrase ne se distingue pas du texte par la seule couleur (WCAG 1.4.1) :
 * la classe `link` le souligne en permanence, et son survol change visiblement de style.
 */
class InlineLinkStyleTest extends TestCase
{
    public function test_inline_links_are_underlined_without_hover(): void
    {
        $base = preg_replace('/&:hover\s*\{[^}]*\}/', '', $this->linkUtility());

        $this->assertMatchesRegularExpression('/text-decoration-line:\s*underline;/', (string) $base);
    }

    public function test_hovering_an_inline_link_changes_its_style(): void
    {
        $matched = preg_match('/&:hover\s*\{([^}]*)\}/', $this->linkUtility(), $hover);

        $this->assertSame(1, $matched, 'Le survol de .link n’a pas de style.');
        $this->assertStringContainsString('color: var(--color-accent-hover);', $hover[1]);
        $this->assertMatchesRegularExpression('/text-decoration-thickness:\s*2px;/', $hover[1]);
    }

    public function test_coloured_text_links_in_views_use_the_link_class(): void
    {
        $offenders = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                if (preg_match('/<a\s[^>]*class="(?:[^"]*\s)?text-accent[\s"]/', $line) === 1) {
                    $offenders[] = $file->getRelativePathname().':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $offenders, 'Lien coloré sans la classe link (non souligné).');
    }

    private function linkUtility(): string
    {
        $css = File::get(resource_path('css/app.css'));
        $matched = preg_match('/@utility link\s*\{((?:[^{}]|\{[^{}]*\})*)\}/', $css, $matches);

        $this->assertSame(1, $matched, '@utility link introuvable dans app.css.');

        return $matches[1];
    }
}
