<?php

namespace App\Support;

use Closure;

/**
 * Texte prêt pour la police des PDF (DejaVu Sans, dompdf) : elle n'a aucun emoji, qui
 * sortiraient en carrés vides. Chaque emoji, avec ses variantes (couleur de peau, famille
 * jointe par U+200D, drapeau), devient un seul « ? » ; les sélecteurs de variante et
 * jointures isolés disparaissent. Les symboles que la police dessine (❤, ✓, ©) restent.
 * Seul l'affichage change : la copie figée de la facture garde le texte d'origine.
 */
final class PdfText
{
    public const REPLACEMENT = '?';

    private const EMOJI_SEQUENCE = '/[\x{1F1E6}-\x{1F1FF}]{2}|[\x{1F000}-\x{1FAFF}][\x{FE0F}\x{1F3FB}-\x{1F3FF}]*(?:\x{200D}[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}][\x{FE0F}\x{1F3FB}-\x{1F3FF}]*)*/u';

    private const INVISIBLE_JOINERS = '/[\x{FE0F}\x{200D}]/u';

    /**
     * `$isDrawable` dit si la police dessine un caractère : tout autre caractère (idéogramme, thaï, ⭐…)
     * devient « ? » lui aussi. dompdf le dessinerait sinon avec une police non intégrable, que le PDF/A refuse.
     *
     * @param  (Closure(string): bool)|null  $isDrawable
     */
    public static function clean(string $text, ?Closure $isDrawable = null): string
    {
        $cleaned = self::withoutEmoji($text);

        if ($isDrawable === null) {
            return $cleaned;
        }

        return implode('', array_map(
            fn (string $character): string => $isDrawable($character) ? $character : self::REPLACEMENT,
            mb_str_split($cleaned),
        ));
    }

    private static function withoutEmoji(string $text): string
    {
        $withoutEmoji = preg_replace(self::EMOJI_SEQUENCE, self::REPLACEMENT, $text) ?? $text;

        return preg_replace(self::INVISIBLE_JOINERS, '', $withoutEmoji) ?? $withoutEmoji;
    }
}
