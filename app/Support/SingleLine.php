<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Texte saisi ramené à une seule ligne, sans caractère de contrôle ni invisible : il finit
 * sur une facture (PDF, puis XML). Les liants U+200C et U+200D restent : ils assemblent des
 * emojis et certaines écritures.
 */
class SingleLine
{
    public static function clean(string $value): string
    {
        $line = Str::squish((string) preg_replace('/(?![\s\x{200C}\x{200D}])\p{C}/u', '', $value));

        // Des liants seuls ne s'affichent pas : le champ est vide.
        return preg_match('/^[\s\x{200C}\x{200D}]*$/u', $line) === 1 ? '' : $line;
    }
}
