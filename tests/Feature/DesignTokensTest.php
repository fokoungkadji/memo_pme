<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Les couleurs de l'interface ne viennent que des variables du thème
 * (resources/css/app.css) : le mode sombre (tâche 12.6) n'aura qu'à changer leurs
 * valeurs. Une classe de la palette par défaut de Tailwind (bg-slate-50,
 * text-indigo-700…) écrite dans une vue échapperait au thème.
 */
class DesignTokensTest extends TestCase
{
    private const DEFAULT_PALETTE_CLASS = '/(?<![\w-])(?:[\w-]+:)*(?:bg|text|border|ring|ring-offset|outline|divide|fill|stroke|from|via|to|accent|caret|decoration|placeholder|shadow)-(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}(?:\/\d+)?(?![\w-])/';

    private const FIXED_COLOUR_CLASS = '/(?<![\w-])(?:[\w-]+:)*(?:bg|text|border|ring)-(?:white|black)(?![\w-])/';

    public function test_views_and_scripts_use_only_theme_colours(): void
    {
        $offenders = [];

        foreach ($this->interfaceFiles() as $file) {
            $content = $file->getContents();

            foreach ([self::DEFAULT_PALETTE_CLASS, self::FIXED_COLOUR_CLASS] as $pattern) {
                if (preg_match_all($pattern, $content, $matches) > 0) {
                    $offenders[] = $file->getRelativePathname().' : '.implode(', ', array_unique($matches[0]));
                }
            }
        }

        $this->assertSame([], $offenders, "Couleurs écrites en dur au lieu des variables du thème :\n".implode("\n", $offenders));
    }

    public function test_every_theme_colour_is_defined_once_as_a_css_variable(): void
    {
        $css = File::get(resource_path('css/app.css'));

        preg_match_all('/--color-([\w-]+):\s*var\(--mp-([\w-]+)\)/', $css, $themeColours, PREG_SET_ORDER);
        $this->assertNotEmpty($themeColours, 'Aucune couleur du thème branchée sur une variable.');

        foreach ($themeColours as [, $utility, $variable]) {
            $this->assertSame($utility, $variable, "--color-{$utility} doit lire --mp-{$utility}.");
            $this->assertMatchesRegularExpression(
                '/:root\s*\{[^}]*--mp-'.preg_quote($variable, '/').':/s',
                $css,
                "La variable --mp-{$variable} n'a pas de valeur dans :root."
            );
        }
    }

    public function test_the_theme_covers_the_required_roles(): void
    {
        $css = File::get(resource_path('css/app.css'));

        foreach (['canvas', 'surface', 'ink', 'muted', 'line', 'accent', 'success', 'danger', 'warning', 'focus'] as $role) {
            $this->assertStringContainsString("--color-{$role}: var(--mp-{$role})", $css, "Rôle de couleur manquant : {$role}");
        }
    }

    public function test_the_interface_font_is_served_by_the_site(): void
    {
        $css = File::get(resource_path('css/app.css'));

        foreach ([400, 500, 600] as $weight) {
            $file = "inter-latin-{$weight}-normal.woff2";

            $this->assertFileExists(resource_path("fonts/inter/{$file}"));
            $this->assertStringContainsString("../fonts/inter/{$file}", $css);
        }

        $this->assertFileExists(resource_path('fonts/inter/LICENSE.txt'));
        $this->assertDoesNotMatchRegularExpression('#https?://#', $css, 'La CSP (font-src \'self\') refuse une police externe.');
    }

    /**
     * @return list<SplFileInfo>
     */
    private function interfaceFiles(): array
    {
        $views = array_filter(
            File::allFiles(resource_path('views')),
            fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), '.blade.php'),
        );

        return [...array_values($views), ...File::allFiles(resource_path('js'))];
    }
}
