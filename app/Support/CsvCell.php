<?php

namespace App\Support;

/**
 * Cellules d'un fichier CSV pour un tableur français (docs/security.md § 16) : séparateur « ; », lignes terminées
 * par CRLF.
 *
 * `text()` protège tout texte qui vient de la base (email, nom de modèle…) :
 *  1. injection de formules : une cellule qui commence par `=`, `+`, `-`, `@`, une tabulation ou un retour
 *     chariot reçoit une apostrophe devant, que le tableur lit comme « texte » (OWASP, « CSV Injection ») ;
 *  2. une cellule qui contient le séparateur, un guillemet ou un saut de ligne est mise entre guillemets,
 *     les guillemets internes étant doublés (RFC 4180).
 * Les nombres sont formatés par le code lui-même : ils ne passent pas par `text()`.
 */
final class CsvCell
{
    public const string SEPARATOR = ';';

    public const string LINE_END = "\r\n";

    private const string FORMULA_PREFIXES = "=+-@\t\r";

    public static function text(string $value): string
    {
        if ($value !== '' && str_contains(self::FORMULA_PREFIXES, $value[0])) {
            $value = "'".$value;
        }

        if (strpbrk($value, self::SEPARATOR."\"\r\n") === false) {
            return $value;
        }

        return '"'.str_replace('"', '""', $value).'"';
    }

    /**
     * Les cellules (déjà protégées) d'une ligne, sans la fin de ligne.
     *
     * @param  list<string>  $cells
     */
    public static function line(array $cells): string
    {
        return implode(self::SEPARATOR, $cells);
    }
}
