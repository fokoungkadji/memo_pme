<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Contrastes des deux thèmes (WCAG 2.2 AA), calculés à partir des valeurs de
 * resources/css/app.css : une couleur modifiée plus tard qui ferait tomber un
 * contraste sous le seuil fait échouer ce test.
 *
 * Seuils : 4,5:1 pour du texte, 3:1 pour une bordure de champ ou l'anneau de focus.
 */
class ThemeContrastTest extends TestCase
{
    private const float TEXT = 4.5;

    private const float NON_TEXT = 3.0;

    /**
     * Paires réellement utilisées par les vues : [texte ou trait, fond, seuil].
     *
     * @var list<array{0: string, 1: string, 2: float}>
     */
    private const PAIRS = [
        // Texte courant, secondaire et discret sur tous les fonds de page.
        ['ink', 'canvas', self::TEXT], ['ink', 'surface', self::TEXT], ['ink', 'surface-muted', self::TEXT], ['ink', 'hover', self::TEXT],
        ['ink-soft', 'surface-muted', self::TEXT], ['focus', 'surface-muted', self::NON_TEXT], ['focus', 'hover', self::NON_TEXT],
        ['ink-soft', 'canvas', self::TEXT], ['ink-soft', 'surface', self::TEXT], ['ink-soft', 'hover', self::TEXT],
        ['muted', 'canvas', self::TEXT], ['muted', 'surface', self::TEXT], ['muted', 'surface-muted', self::TEXT], ['muted', 'hover', self::TEXT],
        // Liens, onglet actif, messages d'erreur et de réussite écrits sur la surface.
        ['accent', 'surface', self::TEXT], ['accent', 'canvas', self::TEXT], ['accent', 'surface-muted', self::TEXT], ['accent', 'hover', self::TEXT], ['accent-hover', 'surface', self::TEXT],
        ['danger', 'surface', self::TEXT], ['success', 'surface', self::TEXT], ['warning', 'surface', self::TEXT],
        // Badges et messages (<x-badge>, <x-alert>).
        ['ink-soft', 'neutral-soft', self::TEXT], ['accent', 'accent-soft', self::TEXT], ['success', 'success-soft', self::TEXT],
        ['danger', 'danger-soft', self::TEXT], ['warning', 'warning-soft', self::TEXT],
        // Boutons principal et destructif (<x-button>), infobulle de la barre repliée.
        ['on-accent', 'accent', self::TEXT], ['on-accent', 'accent-hover', self::TEXT],
        ['on-accent', 'danger', self::TEXT], ['on-accent', 'danger-hover', self::TEXT],
        ['surface', 'ink', self::TEXT],
        // Bordure des champs (posés sur une carte, sur le fond de page ou sur un fond teinté) et anneau de focus.
        ['line-strong', 'surface', self::NON_TEXT], ['line-strong', 'canvas', self::NON_TEXT], ['line-strong', 'surface-muted', self::NON_TEXT],
        ['line-strong', 'hover', self::NON_TEXT], ['line-strong', 'accent-soft', self::NON_TEXT],
        ['focus', 'surface', self::NON_TEXT], ['focus', 'canvas', self::NON_TEXT],
        // Barre de progression (<x-progress-bar>) : remplissage accent sur la piste neutre.
        ['accent', 'neutral-soft', self::NON_TEXT],
    ];

    /**
     * @return array<string, array{0: string}>
     */
    public static function themes(): array
    {
        return ['clair' => [':root'], 'sombre' => ["[data-theme='dark']"]];
    }

    #[DataProvider('themes')]
    public function test_every_colour_pair_meets_wcag_aa(string $selector): void
    {
        $colours = $this->coloursOf($selector);
        $failures = [];

        foreach (self::PAIRS as [$foreground, $background, $minimum]) {
            $ratio = $this->contrast($colours[$foreground], $colours[$background]);

            if ($ratio < $minimum) {
                $failures[] = sprintf('%s sur %s : %.2f:1 (minimum %.1f:1)', $foreground, $background, $ratio, $minimum);
            }
        }

        $this->assertSame([], $failures, "Contrastes insuffisants ({$selector}) :\n".implode("\n", $failures));
    }

    public function test_the_dark_theme_redefines_every_colour_variable(): void
    {
        $light = array_keys($this->variablesOf(':root'));
        $dark = array_keys($this->variablesOf("[data-theme='dark']"));

        $this->assertSame([], array_values(array_diff($light, $dark)), 'Variables absentes du thème sombre.');
        $this->assertSame([], array_values(array_diff($dark, $light)), 'Variables du thème sombre inconnues du thème clair.');
    }

    public function test_each_theme_declares_its_colour_scheme(): void
    {
        $this->assertSame('light', $this->declarationOf(':root', 'color-scheme'));
        $this->assertSame('dark', $this->declarationOf("[data-theme='dark']", 'color-scheme'));
    }

    /**
     * Couleurs opaques du bloc (le fond semi-transparent des fenêtres n'est pas un fond de texte).
     *
     * @return array<string, string>
     */
    private function coloursOf(string $selector): array
    {
        return array_filter(
            $this->variablesOf($selector),
            fn (string $value): bool => preg_match('/^#[0-9a-f]{6}$/i', $value) === 1,
        );
    }

    /**
     * @return array<string, string>
     */
    private function variablesOf(string $selector): array
    {
        preg_match_all('/--mp-([\w-]+):\s*([^;]+);/', $this->block($selector), $matches, PREG_SET_ORDER);

        $variables = [];

        foreach ($matches as [, $name, $value]) {
            $variables[$name] = trim($value);
        }

        return $variables;
    }

    private function declarationOf(string $selector, string $property): ?string
    {
        $matched = preg_match('/(?<![\w-])'.preg_quote($property, '/').':\s*([^;]+);/', $this->block($selector), $matches);

        return $matched === 1 ? trim($matches[1]) : null;
    }

    private function block(string $selector): string
    {
        $css = File::get(resource_path('css/app.css'));
        $matched = preg_match('/^'.preg_quote($selector, '/').'\s*\{([^}]*)\}/m', $css, $matches);

        $this->assertSame(1, $matched, "Bloc {$selector} introuvable dans app.css.");

        return $matches[1];
    }

    private function contrast(string $first, string $second): float
    {
        $lighter = max($this->luminance($first), $this->luminance($second));
        $darker = min($this->luminance($first), $this->luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /**
     * Luminance relative (WCAG) d'une couleur #rrggbb.
     */
    private function luminance(string $hex): float
    {
        $channels = array_map(
            function (string $pair): float {
                $value = hexdec($pair) / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            },
            str_split(ltrim($hex, '#'), 2),
        );

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
