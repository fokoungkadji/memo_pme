<?php

namespace App\Services\TextExtraction;

use Smalot\PdfParser\Page;
use Throwable;

/**
 * Texte d'une page PDF en gardant les cellules de tableau séparées.
 *
 * `Page::getText()` de smalot/pdfparser colle les fragments de texte d'une même ligne
 * (« Région » et « Chiffre » donnent « RégionChiffre »). Ici on lit les fragments avec leur position
 * (`getDataTm()`), dans l'ordre du flux du PDF (l'ordre de lecture de la page, colonnes comprises),
 * et on décide entre deux fragments voisins d'une même ligne :
 *  - rien quand l'un finit ou l'autre commence par une espace, ou à une frontière de ponctuation
 *    (un mot en gras suivi d'une virgule reste « gras, ») ;
 *  - une espace quand l'écart est celui d'un mot ;
 *  - « | » quand l'écart est large : c'est le séparateur de cellules que le DOCX produit aussi.
 *
 * La largeur d'un caractère est estimée sur la page elle-même (smalot ne donne pas la police). Si
 * la lecture par position perd du texte par rapport à `getText()` ou échoue, on revient à `getText()`.
 */
class PdfPageTextBuilder
{
    /** Deux fragments dont les ordonnées diffèrent de moins que ceci (unités PDF) sont sur la même ligne. */
    private const LINE_TOLERANCE = 1.5;

    /** Largeur d'un caractère quand la page ne permet pas de l'estimer. */
    private const DEFAULT_CHAR_WIDTH = 5.0;

    /** Écart (en largeurs de caractère) à partir duquel deux fragments sont deux cellules. */
    private const CELL_GAP_RATIO = 1.0;

    /** Écart (en largeurs de caractère) à partir duquel deux fragments sont deux mots. */
    private const WORD_GAP_RATIO = 0.3;

    /** Part minimale des lettres et chiffres de `getText()` que la lecture par position doit retrouver. */
    private const MIN_ALPHANUMERIC_RATIO = 0.9;

    public function build(Page $page): string
    {
        $plainText = $page->getText();

        try {
            $positioned = $this->buildFromPositions($page);
        } catch (Throwable) {
            return $plainText;
        }

        if ($positioned === '' || $this->alphanumericCount($positioned) < self::MIN_ALPHANUMERIC_RATIO * $this->alphanumericCount($plainText)) {
            return $plainText;
        }

        return $positioned;
    }

    private function buildFromPositions(Page $page): string
    {
        $fragments = [];

        foreach ($page->getDataTm() as $entry) {
            $text = (string) ($entry[1] ?? '');

            if ($text === '') {
                continue;
            }

            $fragments[] = ['x' => (float) $entry[0][4], 'y' => (float) $entry[0][5], 'text' => $text];
        }

        $charWidth = $this->estimateCharWidth($fragments);
        $result = '';
        $previous = null;

        foreach ($fragments as $fragment) {
            if ($previous === null) {
                $result = $fragment['text'];
            } elseif ($this->isSameLine($previous, $fragment)) {
                $result .= $this->separator($previous, $fragment, $charWidth).$fragment['text'];
            } else {
                $result .= "\n".$fragment['text'];
            }

            $previous = $fragment;
        }

        return $result;
    }

    /**
     * @param  array{x: float, y: float, text: string}  $previous
     * @param  array{x: float, y: float, text: string}  $current
     */
    private function isSameLine(array $previous, array $current): bool
    {
        // Un fragment qui revient à gauche sur la même ordonnée commence une autre ligne (colonnes).
        return abs($current['y'] - $previous['y']) <= self::LINE_TOLERANCE && $current['x'] > $previous['x'];
    }

    /**
     * @param  array{x: float, y: float, text: string}  $previous
     * @param  array{x: float, y: float, text: string}  $current
     */
    private function separator(array $previous, array $current, float $charWidth): string
    {
        $before = $previous['text'];
        $after = $current['text'];

        if (preg_match('/\s$/u', $before) === 1 || preg_match('/^\s/u', $after) === 1) {
            return '';
        }

        // Puce ou numéro de liste suivi de son texte : « • Premier point », pas « • | Premier point ».
        if (preg_match('/^(?:[•◦▪‣∙·*–—-]|\d{1,3}[.)])$/u', $before) === 1) {
            return ' ';
        }

        $gap = ($current['x'] - $previous['x']) - mb_strlen($before) * $charWidth;

        if ($gap >= self::CELL_GAP_RATIO * $charWidth) {
            return ' | ';
        }

        // Typographie : pas d'espace avant une ponctuation fermante ni après une ouvrante, seulement
        // quand l'écart est celui d'un mot, jamais celui d'une cellule (« - » puis « Nord »).
        if (preg_match('/^[.,;:!?)\]}»%’\'…]/u', $after) === 1 || preg_match('/[(\[{«‘’\'\/-]$/u', $before) === 1) {
            return '';
        }

        return match (true) {
            $gap >= self::WORD_GAP_RATIO * $charWidth => ' ',
            default => '',
        };
    }

    /**
     * Largeur moyenne d'un caractère sur la page, mesurée sur du texte courant : un fragment d'au
     * moins 8 caractères qui finit par une espace et est suivi, sur la même ligne, d'un autre
     * fragment (l'écart de départ divisé par le nombre de caractères).
     *
     * @param  list<array{x: float, y: float, text: string}>  $fragments
     */
    private function estimateCharWidth(array $fragments): float
    {
        $widths = [];

        foreach ($fragments as $index => $fragment) {
            $next = $fragments[$index + 1] ?? null;
            $length = mb_strlen($fragment['text']);

            if ($next === null || $length < 8 || ! $this->isSameLine($fragment, $next) || preg_match('/\s$/u', $fragment['text']) !== 1) {
                continue;
            }

            $widths[] = ($next['x'] - $fragment['x']) / $length;
        }

        if ($widths === []) {
            return self::DEFAULT_CHAR_WIDTH;
        }

        sort($widths);
        $median = $widths[intdiv(count($widths), 2)];

        return min(12.0, max(2.0, $median));
    }

    private function alphanumericCount(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]/u', mb_scrub($text, 'UTF-8'));
    }
}
