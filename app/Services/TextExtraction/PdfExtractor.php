<?php

namespace App\Services\TextExtraction;

use App\Enums\ExtractionFailure;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * PDF contenant du texte (smalot/pdfparser, PHP pur).
 *
 * Le texte de chaque page garde les cellules de tableau séparées (PdfPageTextBuilder).
 *
 * Un PDF sans aucune lettre ni aucun chiffre est le plus souvent une image
 * scannée : il est signalé comme tel (l'OCR, en bonus, pourra prendre le relais ici).
 *
 * La limite de décompression de smalot vaut pour chaque flux, pas pour le total :
 * la vraie limite de mémoire est le `memory_limit` du worker. S'il est atteint, le
 * worker meurt et le job finit en ExtractionFailure::ResourceLimit (sans relance).
 */
class PdfExtractor implements TextExtractor
{
    /**
     * Message de smalot/pdfparser pour un PDF chiffré.
     */
    private const ENCRYPTED_MESSAGE = 'Secured pdf';

    public function extract(string $path): string
    {
        $config = new Config;
        // Les images ne servent pas au texte : inutile de les garder en mémoire.
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit((int) config('documents.extraction.pdf_decode_memory_bytes'));

        try {
            $document = (new Parser([], $config))->parseFile($path);
            $builder = new PdfPageTextBuilder;
            // Comme Document::getText() : une page après l'autre, séparées par une ligne vide.
            $text = implode("\n\n", array_map($builder->build(...), $document->getPages()));
        } catch (Throwable $exception) {
            $failure = str_contains($exception->getMessage(), self::ENCRYPTED_MESSAGE)
                ? ExtractionFailure::ProtectedPdf
                : ExtractionFailure::Corrupted;

            throw new ExtractionException($failure, 'Lecture du PDF impossible : '.$exception->getMessage(), $exception);
        }

        if (preg_match('/[\p{L}\p{N}]/u', mb_scrub($text, 'UTF-8')) !== 1) {
            throw new ExtractionException(ExtractionFailure::ScannedPdf, 'Le PDF ne contient ni lettre ni chiffre (image scannée ?).');
        }

        return $text;
    }
}
