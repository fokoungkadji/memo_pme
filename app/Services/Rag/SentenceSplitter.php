<?php

namespace App\Services\Rag;

/**
 * Découpe un texte en phrases, avec les règles du français : pas de coupure après une
 * abréviation (M., Mme, art., n°…), une initiale, un sigle (S.A.), ni dans un nombre
 * ou une date. Une phrase finit par . ! ? ou … suivi d'une espace puis d'une majuscule,
 * d'un chiffre ou d'un guillemet ouvrant.
 */
class SentenceSplitter
{
    /**
     * Abréviations (en minuscules, sans le point) après lesquelles un point ne finit pas la phrase.
     *
     * @var list<string>
     */
    private const ABBREVIATIONS = [
        'm', 'mm', 'mme', 'mmes', 'mlle', 'mlles', 'me', 'dr', 'pr', 'mgr', 'st', 'ste', 'sté',
        'art', 'arts', 'n', 'no', 'nos', 'p', 'pp', 'ex', 'etc', 'cf', 'env', 'vs', 'vol', 'fig',
        'ch', 'chap', 'tél', 'tel', 'bd', 'av', 'réf', 'ref', 'approx', 'resp', 'cie', 'ets',
        'janv', 'févr', 'fevr', 'avr', 'juil', 'sept', 'oct', 'nov', 'déc', 'dec',
    ];

    /**
     * Numéro de titre seul (« Article 1. », « Chapitre IV. ») : son point ne finit pas la phrase quand
     * le numéro ouvre la phrase. Cité en fin de phrase (« voir l’article 3. »), il la finit.
     */
    private const TITLE_NUMBER = '/^(?i:article|chapitre|section|annexe|titre|partie)\s+(?:\d+|[ivxlcIVXLC]+)\.$/u';

    private const BOUNDARY = '/([.!?…]+)([»"”’)\]]*)(\s+)(?=[\p{Lu}\p{N}«"“(\[–—•])/u';

    /**
     * Longueur maximale (en octets) d'un mot examiné avant un point.
     */
    private const MAX_TOKEN_BYTES = 30;

    /**
     * @return list<array{int, int}> Début et fin (exclue) de chaque phrase, en octets, sans les espaces autour.
     */
    public function split(string $text): array
    {
        $begin = strspn($text, " \t\r\n\v\f");
        $end = strlen(rtrim($text));

        if ($begin >= $end) {
            return [];
        }

        $matches = [];
        preg_match_all(self::BOUNDARY, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $sentences = [];
        $start = $begin;

        foreach ($matches as $match) {
            [$dots, $dotsOffset] = $match[1];

            if ($dots === '.' && $match[2][0] === '' && $this->endsAbbreviation($text, $dotsOffset)) {
                continue;
            }

            $sentenceEnd = $match[2][1] + strlen($match[2][0]);

            if ($this->isTitleNumber(substr($text, $start, $sentenceEnd - $start))) {
                continue;
            }

            if ($sentenceEnd > $start) {
                $sentences[] = [$start, $sentenceEnd];
            }

            $start = $match[3][1] + strlen($match[3][0]);
        }

        if ($start < $end) {
            $sentences[] = [$start, $end];
        }

        return $sentences;
    }

    private function isTitleNumber(string $sentence): bool
    {
        return preg_match(self::TITLE_NUMBER, $sentence) === 1;
    }

    private function endsAbbreviation(string $text, int $dotOffset): bool
    {
        $tokenStart = $dotOffset;

        while ($tokenStart > 0 && $dotOffset - $tokenStart < self::MAX_TOKEN_BYTES && strpos(" \t\r\n", $text[$tokenStart - 1]) === false) {
            $tokenStart--;
        }

        if ($dotOffset - $tokenStart >= self::MAX_TOKEN_BYTES) {
            return false;
        }

        $token = substr($text, $tokenStart, $dotOffset - $tokenStart);

        if (! mb_check_encoding($token, 'UTF-8')) {
            return false;
        }

        // « l'art. » : seul « art » est l'abréviation.
        $token = (string) preg_replace('/^(?:.*[\'’])?[(\[«"“‘]*/u', '', $token);

        if ($token === '') {
            return false;
        }

        return in_array(mb_strtolower($token), self::ABBREVIATIONS, true)
            || preg_match('/^\p{Lu}$/u', $token) === 1
            || preg_match('/^\p{L}{1,3}(?:\.\p{L}{1,3})+$/u', $token) === 1;
    }
}
