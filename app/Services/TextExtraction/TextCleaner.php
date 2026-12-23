<?php

namespace App\Services\TextExtraction;

use RuntimeException;

/**
 * Nettoie le texte extrait sans perdre sa structure : les paragraphes (ligne
 * vide) et les retours à la ligne simples sont gardés ; les espaces en trop, les
 * caractères invisibles et les lignes vides répétées disparaissent.
 */
class TextCleaner
{
    /**
     * Espaces typographiques (insécable, fines, cadratin…) et tabulations : une espace simple.
     */
    private const SPACES = '/[\t\x{00A0}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}]/u';

    /**
     * Caractères invisibles : trait d'union conditionnel, espaces sans largeur, BOM.
     */
    private const INVISIBLE = '/[\x{00AD}\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u';

    /**
     * Autres caractères de contrôle, de format ou privés (catégorie Unicode C), sauf le saut de ligne.
     */
    private const OTHER_CONTROLS = '/[^\P{C}\n]/u';

    private const WORD = '/[\p{L}\p{N}]+(?:[\'’\-][\p{L}\p{N}]+)*/u';

    public function clean(string $text): string
    {
        // Un octet invalide ferait échouer les expressions Unicode : il est remplacé.
        $text = mb_scrub($text, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        $text = $this->replace(self::SPACES, ' ', $text);
        $text = $this->replace(self::INVISIBLE, '', $text);
        $text = $this->replace(self::OTHER_CONTROLS, '', $text);
        $text = $this->replace('/ {2,}/', ' ', $text);
        $text = $this->replace('/^ +| +$/m', '', $text);
        $text = $this->replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    public function countWords(string $text): int
    {
        return (int) preg_match_all(self::WORD, $text);
    }

    private function replace(string $pattern, string $replacement, string $text): string
    {
        $result = preg_replace($pattern, $replacement, $text);

        if ($result === null) {
            throw new RuntimeException('Nettoyage du texte impossible : '.preg_last_error_msg());
        }

        return $result;
    }
}
