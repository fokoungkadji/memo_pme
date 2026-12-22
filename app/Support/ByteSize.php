<?php

namespace App\Support;

/**
 * Taille de fichier lisible, en français (« 1,5 Mo »), sans l'extension `intl`
 * (absente du serveur) : unités binaires (1 Ko = 1 024 octets), une décimale au plus.
 */
final class ByteSize
{
    private const UNITS = ['Ko', 'Mo', 'Go', 'To'];

    private const STEP = 1024;

    private const NO_BREAK_SPACE = "\u{00A0}";

    public static function format(int $bytes): string
    {
        if ($bytes < self::STEP) {
            return $bytes.self::NO_BREAK_SPACE.($bytes > 1 ? 'octets' : 'octet');
        }

        $value = $bytes;
        $unit = '';

        foreach (self::UNITS as $unit) {
            $value /= self::STEP;

            if ($value < self::STEP) {
                break;
            }
        }

        $rounded = round($value, 1);
        $decimals = $rounded == floor($rounded) ? 0 : 1;

        return number_format($rounded, $decimals, ',', self::NO_BREAK_SPACE).self::NO_BREAK_SPACE.$unit;
    }
}
