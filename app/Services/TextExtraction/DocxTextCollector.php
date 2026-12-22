<?php

namespace App\Services\TextExtraction;

use XMLReader;

/**
 * Parcourt `word/document.xml` en flux et rassemble le texte en blocs séparés par
 * une ligne vide : un bloc par paragraphe (titres compris), un bloc par tableau
 * (une ligne par rangée, cellules séparées par « | »).
 *
 * Objet à usage unique (il garde l'état du parcours) : DocxExtractor en crée un
 * par document.
 */
final class DocxTextCollector
{
    /**
     * Espaces de noms de Word : format « transitionnel » (le plus courant) et « strict ».
     */
    private const WORD_NAMESPACES = [
        'http://schemas.openxmlformats.org/wordprocessingml/2006/main',
        'http://purl.oclc.org/ooxml/wordprocessingml/main',
    ];

    /**
     * Word enregistre une zone de texte deux fois (mc:Choice et mc:Fallback, pour les
     * anciennes versions) : la copie de secours est sautée pour ne pas doubler le texte.
     */
    private const MARKUP_COMPATIBILITY_NAMESPACE = 'http://schemas.openxmlformats.org/markup-compatibility/2006';

    private const CELL_SEPARATOR = ' | ';

    /** @var list<string> blocs de premier niveau, dans l'ordre du document */
    private array $blocks = [];

    /** Texte du paragraphe en cours. */
    private string $paragraph = '';

    /** @var list<string> paragraphes englobants (une zone de texte contient ses propres paragraphes) */
    private array $outerParagraphs = [];

    /** @var list<array{rows: list<string>, cells: list<string>, cell: list<string>}> tableaux ouverts (imbriqués) */
    private array $tables = [];

    public function collect(XMLReader $reader): string
    {
        $hasNode = $reader->read();

        while ($hasNode) {
            if ($this->isFallbackCopy($reader)) {
                // Saute tout le sous-arbre, jusqu'au nœud suivant de même niveau.
                $hasNode = $reader->next();

                continue;
            }

            if (in_array($reader->namespaceURI, self::WORD_NAMESPACES, true)) {
                $this->visit($reader);
            }

            $hasNode = $reader->read();
        }

        return implode("\n\n", $this->blocks);
    }

    private function isFallbackCopy(XMLReader $reader): bool
    {
        return $reader->nodeType === XMLReader::ELEMENT
            && $reader->localName === 'Fallback'
            && $reader->namespaceURI === self::MARKUP_COMPATIBILITY_NAMESPACE;
    }

    private function visit(XMLReader $reader): void
    {
        if ($reader->nodeType === XMLReader::ELEMENT) {
            $this->openElement($reader);

            // <w:p/> n'a pas de balise fermante : on le referme tout de suite.
            if ($reader->isEmptyElement) {
                $this->closeElement($reader->localName);
            }
        } elseif ($reader->nodeType === XMLReader::END_ELEMENT) {
            $this->closeElement($reader->localName);
        }
    }

    private function openElement(XMLReader $reader): void
    {
        match ($reader->localName) {
            't' => $this->paragraph .= $reader->readString(),
            'tab' => $this->paragraph .= ' ',
            'br', 'cr' => $this->paragraph .= "\n",
            'p' => $this->startParagraph(),
            'tbl' => $this->tables[] = ['rows' => [], 'cells' => [], 'cell' => []],
            default => null,
        };
    }

    private function closeElement(string $name): void
    {
        match ($name) {
            'p' => $this->endParagraph(),
            'tc' => $this->endCell(),
            'tr' => $this->endRow(),
            'tbl' => $this->endTable(),
            default => null,
        };
    }

    private function startParagraph(): void
    {
        $this->outerParagraphs[] = $this->paragraph;
        $this->paragraph = '';
    }

    private function endParagraph(): void
    {
        $text = trim($this->paragraph);
        $this->paragraph = array_pop($this->outerParagraphs) ?? '';

        $this->addBlock($text);
    }

    private function endCell(): void
    {
        $table = array_key_last($this->tables);

        if ($table === null) {
            return;
        }

        $this->tables[$table]['cells'][] = implode(' ', $this->tables[$table]['cell']);
        $this->tables[$table]['cell'] = [];
    }

    private function endRow(): void
    {
        $table = array_key_last($this->tables);

        if ($table === null) {
            return;
        }

        $cells = array_values(array_filter($this->tables[$table]['cells'], static fn (string $cell): bool => $cell !== ''));
        $this->tables[$table]['cells'] = [];

        if ($cells !== []) {
            $this->tables[$table]['rows'][] = implode(self::CELL_SEPARATOR, $cells);
        }
    }

    private function endTable(): void
    {
        $table = array_pop($this->tables);

        if ($table !== null) {
            $this->addBlock(implode("\n", $table['rows']));
        }
    }

    /**
     * Un texte va dans la cellule en cours s'il est dans un tableau, sinon il devient un bloc.
     */
    private function addBlock(string $text): void
    {
        if ($text === '') {
            return;
        }

        $table = array_key_last($this->tables);

        if ($table === null) {
            $this->blocks[] = $text;

            return;
        }

        $this->tables[$table]['cell'][] = $text;
    }
}
