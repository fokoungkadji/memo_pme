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
 * Une ponctuation fermante est toujours collée : un passage en gras est plus large que la
 * largeur estimée et ferait croire à une cellule (« 14 caractères » puis « . »).
 *
 * Tableaux : dompdf écrit les cellules l'une après l'autre ; une cellule qui passe à la ligne est
 * suivie, plus bas, de sa suite, puis la cellule voisine remonte à la hauteur de la ligne. La suite
 * reste dans sa cellule et la ligne du tableau reste une seule ligne de texte. Dans un tableau, un
 * fragment qui commence au début d'une colonne déjà vue est une cellule, même collé à sa voisine.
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

    /** Deux abscisses qui diffèrent de moins que ceci (unités PDF) sont le début d'une même colonne. */
    private const COLUMN_TOLERANCE = 2.0;

    /** Écart vertical maximal (unités PDF) entre deux lignes d'une même cellule. */
    private const MAX_WRAP_STEP = 30.0;

    /** Nombre maximal de lignes examinées pour savoir si une première cellule passe à la ligne. */
    private const MAX_WRAPPED_LINES = 8;

    private const CELL_SEPARATOR = ' | ';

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
        $rows = [];
        $row = null;
        $columns = [];
        $tableRowStep = 0.0;
        $previous = null;

        foreach ($fragments as $index => $fragment) {
            if ($row === null) {
                $row = $this->newRow($fragment);
            } elseif ($this->isSameLine($previous, $fragment)) {
                $separator = $this->separator($previous, $fragment, $charWidth, $columns);
                $row = $separator === self::CELL_SEPARATOR
                    ? $this->withNewCell($row, $fragment)
                    : $this->withText($row, $separator.$fragment['text']);
            } elseif ($this->returnsToRow($row, $fragment)) {
                $row = $this->withNewCell($row, $fragment);
            } elseif ($this->wrapsCell($fragments, $index, $row, $previous)) {
                $row = $this->withCellLine($row, $fragment);
            } else {
                // Écart depuis la dernière ligne de la rangée plus grand que tout écart vu dans le tableau :
                // la ligne suivante en est sortie (un paragraphe qui suit ne reprend pas ses colonnes).
                $step = $row['bottom'] - $fragment['y'];
                $leavesTable = $tableRowStep > 0.0 && $step > $tableRowStep + self::LINE_TOLERANCE;
                [$columns, $tableRowStep] = count($row['cells']) > 1 && ! $leavesTable
                    ? [[...$columns, ...array_column($row['cells'], 'x')], max($tableRowStep, $step)]
                    : [[], 0.0];

                $rows[] = $this->renderRow($row);
                $row = $this->newRow($fragment);
            }

            $previous = $fragment;
        }

        if ($row !== null) {
            $rows[] = $this->renderRow($row);
        }

        return implode("\n", $rows);
    }

    /**
     * Une ligne de la page en cours de lecture : son ordonnée et ses cellules, chacune avec son abscisse
     * et ses lignes (une cellule de tableau peut passer à la ligne).
     *
     * @param  array{x: float, y: float, text: string}  $fragment
     * @return array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}
     */
    private function newRow(array $fragment): array
    {
        return ['y' => $fragment['y'], 'bottom' => $fragment['y'], 'cells' => [['x' => $fragment['x'], 'lines' => [$fragment['text']]]]];
    }

    /**
     * @param  array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}  $row
     * @param  array{x: float, y: float, text: string}  $fragment
     * @return array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}
     */
    private function withNewCell(array $row, array $fragment): array
    {
        $row['cells'][] = ['x' => $fragment['x'], 'lines' => [$fragment['text']]];

        return $row;
    }

    /**
     * Ajoute du texte à la dernière ligne de la dernière cellule.
     *
     * @param  array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}  $row
     * @return array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}
     */
    private function withText(array $row, string $text): array
    {
        $cell = array_key_last($row['cells']);
        $line = array_key_last($row['cells'][$cell]['lines']);
        $row['cells'][$cell]['lines'][$line] .= $text;

        return $row;
    }

    /**
     * @param  array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}  $row
     * @param  array{x: float, y: float, text: string}  $fragment
     * @return array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}
     */
    private function withCellLine(array $row, array $fragment): array
    {
        $row['cells'][array_key_last($row['cells'])]['lines'][] = $fragment['text'];
        $row['bottom'] = min($row['bottom'], $fragment['y']);

        return $row;
    }

    /**
     * Après la suite d'une cellule, plus bas, le fragment suivant remonte à la hauteur de la ligne du
     * tableau, plus à droite : c'est la cellule suivante de la même ligne.
     *
     * @param  array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}  $row
     * @param  array{x: float, y: float, text: string}  $fragment
     */
    private function returnsToRow(array $row, array $fragment): bool
    {
        $cell = $row['cells'][array_key_last($row['cells'])];

        return count($cell['lines']) > 1
            && abs($fragment['y'] - $row['y']) <= self::LINE_TOLERANCE
            && $fragment['x'] > $cell['x'] + self::COLUMN_TOLERANCE;
    }

    /**
     * Un fragment juste en dessous, aligné sur le début de la cellule en cours, continue cette cellule
     * quand c'est une cellule de tableau : soit la ligne a déjà plusieurs cellules, soit la lecture
     * remonte ensuite à la hauteur de la ligne, plus à droite. Les lignes d'un paragraphe, alignées
     * elles aussi, ne remontent jamais : elles restent des lignes à part.
     *
     * @param  list<array{x: float, y: float, text: string}>  $fragments
     * @param  array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}  $row
     * @param  array{x: float, y: float, text: string}  $previous
     */
    private function wrapsCell(array $fragments, int $index, array $row, array $previous): bool
    {
        $cellX = $row['cells'][array_key_last($row['cells'])]['x'];

        if (! $this->continuesBelow($previous, $fragments[$index], $cellX)) {
            return false;
        }

        // Limite connue : une rangée dont seule la dernière cellule est remplie se lit comme la suite de la
        // cellule du dessus (même abscisse, rien à droite), indiscernable d'une dernière cellule passée à la ligne,
        // bien plus fréquente (« 4 440,00 » puis « € »).
        if (count($row['cells']) > 1) {
            return true;
        }

        $last = $fragments[$index];
        $limit = min(count($fragments), $index + 1 + self::MAX_WRAPPED_LINES);

        for ($next = $index + 1; $next < $limit; $next++) {
            if ($this->continuesBelow($last, $fragments[$next], $cellX)) {
                $last = $fragments[$next];

                continue;
            }

            return abs($fragments[$next]['y'] - $row['y']) <= self::LINE_TOLERANCE
                && $fragments[$next]['x'] > $cellX + self::COLUMN_TOLERANCE;
        }

        return false;
    }

    /**
     * @param  array{x: float, y: float, text: string}  $above
     * @param  array{x: float, y: float, text: string}  $fragment
     */
    private function continuesBelow(array $above, array $fragment, float $cellX): bool
    {
        $step = $above['y'] - $fragment['y'];

        return $step > self::LINE_TOLERANCE
            && $step <= self::MAX_WRAP_STEP
            && abs($fragment['x'] - $cellX) <= self::COLUMN_TOLERANCE;
    }

    /**
     * Les lignes d'une cellule sont recollées (sans espace après un trait d'union collé à un mot :
     * « PO-BAR- » puis « 160 » donnent « PO-BAR-160 ») ; les cellules sont séparées par « | ».
     *
     * @param  array{y: float, bottom: float, cells: non-empty-list<array{x: float, lines: non-empty-list<string>}>}  $row
     */
    private function renderRow(array $row): string
    {
        $cells = array_map(function (array $cell): string {
            $text = array_shift($cell['lines']);

            foreach ($cell['lines'] as $line) {
                $glue = preg_match('/(?:\S-|\s)$/u', $text) === 1 ? '' : ' ';
                $text .= $glue.ltrim($line);
            }

            return $text;
        }, $row['cells']);

        return implode(self::CELL_SEPARATOR, $cells);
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
     * @param  list<float>  $columns  Débuts de colonne du tableau en cours (vide hors tableau).
     */
    private function separator(array $previous, array $current, float $charWidth, array $columns): string
    {
        $before = $previous['text'];
        $after = $current['text'];

        if (preg_match('/\s$/u', $before) === 1 || preg_match('/^\s/u', $after) === 1) {
            return '';
        }

        if (preg_match('/^[.,;:!?)\]}»…]/u', $after) === 1) {
            return '';
        }

        foreach ($columns as $column) {
            if (abs($current['x'] - $column) <= self::COLUMN_TOLERANCE) {
                return self::CELL_SEPARATOR;
            }
        }

        // Puce ou numéro de liste suivi de son texte : « • Premier point », pas « • | Premier point ».
        if (preg_match('/^(?:[•◦▪‣∙·*–—-]|\d{1,3}[.)])$/u', $before) === 1) {
            return ' ';
        }

        $gap = ($current['x'] - $previous['x']) - mb_strlen($before) * $charWidth;

        if ($gap >= self::CELL_GAP_RATIO * $charWidth) {
            return self::CELL_SEPARATOR;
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
