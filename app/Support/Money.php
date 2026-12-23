<?php

namespace App\Support;

/**
 * Affichage des montants. Ils sont stockés en centimes (entiers) et ne deviennent
 * jamais des nombres décimaux : la division se fait en texte, à l'affichage.
 */
final class Money
{
    private const NARROW_NO_BREAK_SPACE = "\u{202F}";

    private const NO_BREAK_SPACE = "\u{00A0}";

    /**
     * Format français : « 1 234,56 € » (espaces insécables, virgule décimale).
     */
    public static function format(int $cents, string $currency = 'EUR'): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        $units = number_format(intdiv($absolute, 100), 0, '', self::NARROW_NO_BREAK_SPACE);
        $decimals = str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);

        return $sign.$units.','.$decimals.self::NO_BREAK_SPACE.self::symbol($currency);
    }

    private static function symbol(string $currency): string
    {
        return $currency === 'EUR' ? '€' : $currency;
    }
}
