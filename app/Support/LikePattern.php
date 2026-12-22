<?php

namespace App\Support;

/**
 * Motif LIKE « contient » où `%` et `_` saisis par l'utilisateur sont cherchés tels
 * quels, pas comme jokers SQL. La valeur est ensuite passée en paramètre lié.
 */
final class LikePattern
{
    public static function contains(string $value): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value).'%';
    }

    public static function startsWith(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value).'%';
    }
}
