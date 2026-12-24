<?php

namespace App\Services\Rag;

/**
 * Première étape du découpage : transforme le texte en pièces (phrases, éléments de liste,
 * lignes de tableau, titres), aucune ne dépassant la taille maximale.
 *
 * Trois règles de structure : une ligne de tableau (« | ») reste entière et ne se coupe
 * qu'entre deux cellules ; un élément de liste reste entier s'il tient ; un titre est une
 * ligne seule, courte, numérotée, en majuscules ou terminée par « : ».
 * Le texte lui-même n'est jamais modifié.
 */
class TextSegmenter
{
    private const BULLET = '/^(?:[•●▪◦‣\-–—*]|\d{1,3}[.)]|[a-z]\))\s+\S/u';

    private const NUMBERED_HEADING = '/^(?:(?i:article|chapitre|section|annexe|titre|partie)\s+(?:\d+|[ivxlcIVXLC]+|premier|unique)\b|(?:\d+(?:\.\d+)+[.)]?|\d{1,3}[.)]|[IVXLC]{1,6}[.)])\s+\S)/u';

    /**
     * Titre numéroté au milieu d'un paragraphe (les PDF n'ont pas de ligne vide autour des titres) :
     * le numéro est suivi d'une majuscule (« 1. Champ d'application », « Article 2. Durée »).
     * « Article 12 du règlement… », début d'une phrase, n'en est pas un.
     */
    private const INNER_HEADING = '/^(?:(?i:article|chapitre|section|annexe|titre|partie)\s+(?:\d+|[ivxlcIVXLC]+|premier|unique)(?:\s*[.:–—-]\s*\p{Lu}|$)|(?:\d{1,3}(?:\.\d{1,3})*[.)]|(?:I|[IVXLC]{2,6})[.)])\s+\p{Lu})/u';

    private const HEADING_MAX_CHARACTERS = 80;

    private const SECTION_MAX_CHARACTERS = 120;

    private const CELL_SEPARATOR = ' | ';

    /**
     * @var list<ChunkPiece>
     */
    private array $pieces = [];

    private string $text = '';

    private ?string $section = null;

    private ?int $tableId = null;

    private ?string $tableHeader = null;

    private bool $inHeaderRow = false;

    private int $tableCount = 0;

    public function __construct(
        private readonly int $maxCharacters,
        private readonly SentenceSplitter $sentences = new SentenceSplitter,
    ) {}

    /**
     * @return list<ChunkPiece>
     */
    public function segment(string $text): array
    {
        $this->pieces = [];
        $this->text = $text;
        $this->section = null;
        $this->tableCount = 0;

        $blocks = $this->blocks();
        $lastBlock = count($blocks) - 1;

        foreach ($blocks as $position => $lines) {
            $this->tableId = null;
            $this->tableHeader = null;
            $this->inHeaderRow = false;

            if (count($lines) === 1 && $this->isHeading($lines[0], $position < $lastBlock)) {
                $this->addHeading($lines[0]);

                continue;
            }

            $this->segmentBlock($lines);
        }

        $pieces = $this->pieces;
        $this->pieces = [];
        $this->text = '';

        return $pieces;
    }

    /**
     * Paragraphes : lignes non vides consécutives, avec leurs positions sans les espaces autour.
     *
     * @return list<list<array{int, int}>>
     */
    private function blocks(): array
    {
        $blocks = [];
        $current = [];
        $length = strlen($this->text);
        $position = 0;

        while ($position < $length) {
            $newline = strpos($this->text, "\n", $position);
            $end = $newline === false ? $length : $newline;
            $start = $position + strspn($this->text, " \t\r\v\f", $position, $end - $position);

            while ($end > $start && strpos(" \t\r\v\f", $this->text[$end - 1]) !== false) {
                $end--;
            }

            if ($start === $end) {
                if ($current !== []) {
                    $blocks[] = $current;
                    $current = [];
                }
            } else {
                $current[] = [$start, $end];
            }

            if ($newline === false) {
                break;
            }

            $position = $newline + 1;
        }

        if ($current !== []) {
            $blocks[] = $current;
        }

        return $blocks;
    }

    /**
     * @param  list<array{int, int}>  $lines
     */
    private function segmentBlock(array $lines): void
    {
        $count = count($lines);
        $first = true;
        $index = 0;

        while ($index < $count) {
            [$start, $end] = $lines[$index];
            $line = $this->slice($start, $end);

            if ($this->isInnerHeading($lines, $index)) {
                $this->endTable();
                $this->addHeading($lines[$index]);
                $first = false;
                $index++;

                continue;
            }

            if (str_contains($line, self::CELL_SEPARATOR)) {
                $this->addRow($start, $end, $first);
                $first = false;
                $index++;

                continue;
            }

            $this->endTable();
            $isItem = preg_match(self::BULLET, $line) === 1;
            $last = $index;

            while ($last + 1 < $count && $this->continuesSegment($lines[$last + 1]) && ! $this->isInnerHeading($lines, $last + 1)) {
                $last++;
            }

            $end = $lines[$last][1];

            if ($isItem && $this->length($start, $end) <= $this->maxCharacters) {
                $this->add($start, $end, $first, false);
            } else {
                $this->addSentences($start, $end, $first);
            }

            $first = false;
            $index = $last + 1;
        }

        $this->endTable();
    }

    /**
     * Une ligne qui n'est ni une ligne de tableau ni un nouvel élément de liste prolonge l'élément ou le texte en cours.
     *
     * @param  array{int, int}  $line
     */
    private function continuesSegment(array $line): bool
    {
        $text = $this->slice($line[0], $line[1]);

        if (str_contains($text, self::CELL_SEPARATOR)) {
            return false;
        }

        return preg_match(self::BULLET, $text) !== 1;
    }

    /**
     * @param  array{int, int}  $line
     */
    private function addHeading(array $line): void
    {
        $this->section = $this->sectionName($line);

        if ($this->length($line[0], $line[1]) <= $this->maxCharacters) {
            $this->add($line[0], $line[1], true, false, true);
        } else {
            $this->addFitting($line[0], $line[1], true, false);
        }
    }

    /**
     * Titre numéroté au milieu d'un paragraphe : ligne courte sans ponctuation finale, après une fin de
     * phrase ou une ligne de tableau (ou en tête du paragraphe), suivie d'une ligne qui n'est pas un
     * élément de liste (sinon c'est une liste numérotée).
     *
     * @param  list<array{int, int}>  $lines
     */
    private function isInnerHeading(array $lines, int $index): bool
    {
        if (! isset($lines[$index + 1])) {
            return false;
        }

        $text = $this->slice($lines[$index][0], $lines[$index][1]);

        if (str_contains($text, self::CELL_SEPARATOR)
            || mb_strlen($text) > self::HEADING_MAX_CHARACTERS
            || preg_match('/[.!?;,…:]$/u', $text) === 1
            || preg_match(self::INNER_HEADING, $text) !== 1) {
            return false;
        }

        if (preg_match(self::BULLET, $this->slice($lines[$index + 1][0], $lines[$index + 1][1])) === 1) {
            return false;
        }

        if ($index === 0) {
            return true;
        }

        $previous = $this->slice($lines[$index - 1][0], $lines[$index - 1][1]);

        return str_contains($previous, self::CELL_SEPARATOR) || preg_match('/[.!?…»)]$/u', $previous) === 1;
    }

    private function addRow(int $start, int $end, bool $startsParagraph): void
    {
        if ($this->tableId === null) {
            $this->tableId = ++$this->tableCount;
            $this->tableHeader = mb_substr($this->slice($start, $end), 0, $this->maxCharacters);
            $this->inHeaderRow = true;
        } else {
            $this->inHeaderRow = false;
        }

        if ($this->length($start, $end) <= $this->maxCharacters) {
            $this->add($start, $end, $startsParagraph, true);

            return;
        }

        $row = $this->slice($start, $end);
        $offset = 0;

        foreach (explode(self::CELL_SEPARATOR, $row) as $cell) {
            $cellStart = $start + $offset;
            $offset += strlen($cell) + strlen(self::CELL_SEPARATOR);
            $cellEnd = $cellStart + strlen($cell);
            $cellStart += strspn($this->text, ' ', $cellStart, $cellEnd - $cellStart);

            if ($cellEnd > $cellStart) {
                $this->addSentences($cellStart, $cellEnd, $startsParagraph && $cellStart === $start, true);
            }
        }
    }

    private function endTable(): void
    {
        $this->tableId = null;
        $this->tableHeader = null;
        $this->inHeaderRow = false;
    }

    private function addSentences(int $start, int $end, bool $startsParagraph, bool $isTableRow = false): void
    {
        foreach ($this->sentences->split($this->slice($start, $end)) as [$sentenceStart, $sentenceEnd]) {
            $this->addFitting($start + $sentenceStart, $start + $sentenceEnd, $startsParagraph, $isTableRow);
            $startsParagraph = false;
        }
    }

    /**
     * Ajoute la phrase telle quelle si elle tient, sinon mot par mot.
     */
    private function addFitting(int $start, int $end, bool $startsParagraph, bool $isTableRow): void
    {
        if ($this->length($start, $end) <= $this->maxCharacters) {
            $this->add($start, $end, $startsParagraph, $isTableRow);

            return;
        }

        $words = [];
        preg_match_all('/\S+/u', $this->slice($start, $end), $words, PREG_OFFSET_CAPTURE);

        foreach ($words[0] as [$word, $offset]) {
            $wordStart = $start + $offset;

            if (mb_strlen($word) <= $this->maxCharacters) {
                $this->add($wordStart, $wordStart + strlen($word), $startsParagraph, $isTableRow);
            } else {
                $this->addSlices($word, $wordStart, $startsParagraph, $isTableRow);
            }

            $startsParagraph = false;
        }
    }

    /**
     * Un « mot » plus long que le maximum (une adresse, par exemple) est tranché à la limite.
     */
    private function addSlices(string $word, int $wordStart, bool $startsParagraph, bool $isTableRow): void
    {
        $length = mb_strlen($word);
        $bytes = 0;

        for ($offset = 0; $offset < $length; $offset += $this->maxCharacters) {
            $slice = mb_substr($word, $offset, $this->maxCharacters);
            $this->add($wordStart + $bytes, $wordStart + $bytes + strlen($slice), $startsParagraph, $isTableRow);
            $bytes += strlen($slice);
            $startsParagraph = false;
        }
    }

    private function add(int $start, int $end, bool $startsParagraph, bool $isTableRow, bool $isHeading = false): void
    {
        $this->pieces[] = new ChunkPiece(
            byteStart: $start,
            byteEnd: $end,
            startsParagraph: $startsParagraph,
            isTableRow: $isTableRow,
            isHeading: $isHeading,
            section: $this->section,
            tableId: $this->tableId,
            tableHeader: $this->tableHeader,
            isHeaderRow: $this->inHeaderRow,
        );
    }

    /**
     * @param  array{int, int}  $line
     */
    private function isHeading(array $line, bool $hasFollowingBlock): bool
    {
        $text = $this->slice($line[0], $line[1]);

        if (! $hasFollowingBlock || str_contains($text, self::CELL_SEPARATOR) || mb_strlen($text) > self::HEADING_MAX_CHARACTERS) {
            return false;
        }

        if (preg_match('/[.!?;,…]$/u', $text) === 1) {
            return false;
        }

        if (preg_match(self::NUMBERED_HEADING, $text) === 1) {
            return true;
        }

        if (preg_match('/\p{L}.*:$/u', $text) === 1) {
            return true;
        }

        return preg_match_all('/\p{L}/u', $text) >= 3 && preg_match('/\p{Ll}/u', $text) !== 1;
    }

    /**
     * @param  array{int, int}  $line
     */
    private function sectionName(array $line): string
    {
        $name = (string) preg_replace('/\s+/u', ' ', $this->slice($line[0], $line[1]));

        return mb_substr($name, 0, self::SECTION_MAX_CHARACTERS);
    }

    private function slice(int $start, int $end): string
    {
        return substr($this->text, $start, $end - $start);
    }

    private function length(int $start, int $end): int
    {
        return mb_strlen($this->slice($start, $end));
    }
}
