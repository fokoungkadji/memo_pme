<?php

namespace App\Support;

/**
 * Nombres entiers à la française : « 1 960 », milliers séparés par une espace fine
 * insécable (U+202F), qui ne se coupe pas en fin de ligne. Sans l'extension intl
 * (absente du serveur), d'où `number_format()`.
 */
final class NumberFormat
{
    public const THOUSANDS_SEPARATOR = "\u{202F}";

    public static function integer(int $value): string
    {
        return number_format($value, 0, '', self::THOUSANDS_SEPARATOR);
    }
}
