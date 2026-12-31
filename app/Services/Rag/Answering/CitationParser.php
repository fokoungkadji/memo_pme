<?php

namespace App\Services\Rag\Answering;

/**
 * Lit les citations d'une réponse du modèle (docs/ai.md § 17) : [1], [1][2], [1, 2], [1; 2], [1-3],
 * [1, 3-4] (trait d'union, tiret demi-cadratin ou cadratin pour une plage).
 *
 * Les blocs de code (trois accents graves ou trois tildes, jamais refermés compris) et le code
 * en ligne sont ignorés : un indice de tableau n'est pas une citation. Un numéro qui ne
 * correspond à aucun extrait envoyé est ignoré et compté, jamais une erreur pour l'utilisateur.
 * Une plage est bornée au nombre d'extraits : `[1-99999]` ne boucle pas.
 */
final class CitationParser
{
    /**
     * Au-delà de six chiffres, le nombre est invalide d'office (aucun dépassement d'entier).
     */
    public const int MAX_DIGITS = 6;

    public const string GROUP_PATTERN = '/\[\s*(\d+(?:\s*[-–—]\s*\d+)?(?:\s*[,;]\s*\d+(?:\s*[-–—]\s*\d+)?)*)\s*\]/u';

    /**
     * @param  int  $availableSources  Nombre d'extraits réellement envoyés au modèle (numérotés de 1 à ce nombre).
     */
    public function parse(string $answer, int $availableSources): Citations
    {
        $readable = $this->withoutCode($answer);

        if (preg_match_all(self::GROUP_PATTERN, $readable, $groups) === false) {
            return new Citations([], 0);
        }

        $found = [];
        $invalid = 0;

        foreach ($groups[1] as $inside) {
            foreach (preg_split('/\s*[,;]\s*/', $inside) ?: [] as $part) {
                $invalid += $this->readPart($part, $availableSources, $found);
            }
        }

        return new Citations(array_keys($found), $invalid);
    }

    /**
     * Ajoute les numéros valides de `$part` à `$found` (clé = numéro : ordre d'apparition, sans
     * doublon) et rend le nombre de citations invalides qu'elle contenait (0 ou 1).
     *
     * @param  array<int, true>  $found
     */
    private function readPart(string $part, int $availableSources, array &$found): int
    {
        $bounds = preg_split('/\s*[-–—]\s*/u', $part) ?: [];
        $first = $this->toNumber($bounds[0] ?? '');

        if (count($bounds) === 1) {
            if ($first === null || $first < 1 || $first > $availableSources) {
                return 1;
            }

            $found[$first] = true;

            return 0;
        }

        $last = $this->toNumber($bounds[1]);

        if ($first === null || $last === null || $first > $last) {
            return 1;
        }

        for ($number = max($first, 1); $number <= min($last, $availableSources); $number++) {
            $found[$number] = true;
        }

        return $first < 1 || $last > $availableSources ? 1 : 0;
    }

    private function toNumber(string $digits): ?int
    {
        $significant = ltrim($digits, '0');

        if ($digits === '' || strlen($significant) > self::MAX_DIGITS) {
            return null;
        }

        return (int) $significant;
    }

    /**
     * Le texte dont les blocs de code et le code en ligne sont remplacés par des espaces, octet pour
     * octet : les positions des citations restantes sont celles du texte d'origine (affichage du chat).
     */
    public function maskCode(string $text): string
    {
        $blank = static fn (array $found): string => str_repeat(' ', strlen($found[0]));
        $withoutBlocks = preg_replace_callback('/(```|~~~).*?(?:\1|\z)/s', $blank, $text);
        $withoutInline = preg_replace_callback('/`[^`\n]*`/', $blank, $withoutBlocks ?? $text);

        return $withoutInline ?? $text;
    }

    /**
     * Le texte sans blocs de code ni code en ligne. Un bloc jamais refermé va jusqu'à la fin.
     */
    private function withoutCode(string $text): string
    {
        $withoutBlocks = preg_replace('/(```|~~~).*?(?:\1|\z)/s', ' ', $text);
        $withoutInline = preg_replace('/`[^`\n]*`/', ' ', $withoutBlocks ?? $text);

        return $withoutInline ?? $text;
    }
}
