<?php

namespace App\Services\TextExtraction;

use App\Enums\DocumentType;
use App\Enums\ExtractionFailure;

/**
 * Extrait le texte d'un fichier selon son type, le nettoie et vérifie qu'il est
 * exploitable (au moins une lettre ou un chiffre, longueur maximale).
 */
class TextExtractionService
{
    public function __construct(
        private TxtExtractor $txtExtractor,
        private PdfExtractor $pdfExtractor,
        private DocxExtractor $docxExtractor,
        private TextCleaner $cleaner,
    ) {}

    /**
     * @param  string  $path  chemin absolu du fichier sur le disque des documents
     *
     * @throws ExtractionException
     */
    public function extract(DocumentType $type, string $path): ExtractedText
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new ExtractionException(ExtractionFailure::Unknown, 'Fichier du document introuvable sur le disque.');
        }

        $text = $this->cleaner->clean($this->extractorFor($type)->extract($path));

        if (preg_match('/[\p{L}\p{N}]/u', $text) !== 1) {
            throw new ExtractionException(ExtractionFailure::NoText, 'Le document ne contient aucun texte.');
        }

        $length = mb_strlen($text);
        $maxLength = (int) config('documents.extraction.max_text_characters');

        if ($length > $maxLength) {
            throw new ExtractionException(ExtractionFailure::TooMuchText, "Texte de {$length} caractères (limite : {$maxLength}).");
        }

        return new ExtractedText($text, $this->cleaner->countWords($text));
    }

    public function extractorFor(DocumentType $type): TextExtractor
    {
        return match ($type) {
            DocumentType::Txt => $this->txtExtractor,
            DocumentType::Pdf => $this->pdfExtractor,
            DocumentType::Docx => $this->docxExtractor,
        };
    }
}
