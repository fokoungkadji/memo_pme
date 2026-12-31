<?php

namespace App\Support;

/**
 * Montants de la grille tarifaire de l'IA (docs/ai.md § 26) : des entiers en micro-euros
 * (1 000 000 = 1 €), jamais de nombre à virgule flottante.
 *
 * `parse()` lit un prix tapé en euros (« 0,43 ») et rend les micro-euros exacts, par analyse du
 * texte : 0,29 × 1 000 000 donnerait 289 999,99… en flottant. `format()` fait le chemin inverse.
 */
final class MicroEuros
{
    public const int PER_EURO = 1_000_000;

    /** Chiffres d'euros acceptés à la saisie (au-delà, le texte est refusé avant tout calcul). */
    private const int MAX_WHOLE_DIGITS = 7;

    private const int DECIMALS = 6;

    /**
     * « 0,43 », « 0.43 » ou « 1 000,5 » en micro-euros ; null si le texte n'est pas un montant
     * positif ou nul de six décimales au plus (pas de signe, pas d'exposant, pas de symbole).
     */
    public static function parse(string $text): ?int
    {
        $compact = str_replace([' ', "\u{00A0}", "\u{202F}"], '', $text);

        if (preg_match('/^(\d{1,'.self::MAX_WHOLE_DIGITS.'})(?:[.,](\d{1,'.self::DECIMALS.'}))?$/', $compact, $parts) !== 1) {
            return null;
        }

        $decimals = str_pad($parts[2] ?? '', self::DECIMALS, '0');

        return ((int) $parts[1]) * self::PER_EURO + (int) $decimals;
    }

    /**
     * Micro-euros en euros à la française : au moins deux décimales, les suivantes seulement si
     * elles servent (« 0,43 € », « 0,000564 € »), espace insécable avant le symbole.
     */
    public static function format(int $micros): string
    {
        return self::input($micros)."\u{00A0}€";
    }

    /**
     * Le même montant sans symbole, tel qu'on le tape dans un champ (« 0,43 ») : `parse()` le relit à l'identique.
     */
    public static function input(int $micros): string
    {
        $whole = intdiv($micros, self::PER_EURO);
        $fraction = str_pad((string) ($micros % self::PER_EURO), self::DECIMALS, '0', STR_PAD_LEFT);
        $decimals = str_pad(rtrim($fraction, '0'), 2, '0');

        return NumberFormat::integer($whole).','.$decimals;
    }

    /**
     * Le montant pour un fichier lu par un tableur (export CSV) : virgule décimale, six décimales fixes et
     * aucun séparateur de milliers (« 1234,567890 »), pour qu'il reste un nombre que le tableur additionne.
     */
    public static function plain(int $micros): string
    {
        return intdiv($micros, self::PER_EURO).','.str_pad((string) ($micros % self::PER_EURO), self::DECIMALS, '0', STR_PAD_LEFT);
    }
}
