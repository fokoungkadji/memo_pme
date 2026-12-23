<?php

namespace App\Services\TextExtraction;

use App\Enums\ExtractionFailure;
use ErrorException;
use Throwable;
use XMLReader;
use ZipArchive;

/**
 * Document Word (DOCX) : paragraphes, titres et cellules de tableau, dans l'ordre
 * du document. Les titres sont des paragraphes comme les autres (leur style ne
 * change pas leur texte) ; une ligne de tableau devient « cellule | cellule ».
 *
 * Lecture directe de `word/document.xml`, sans bibliothèque de traitement de texte,
 * pour contrôler ce qui est décompressé :
 * - archive piégée : nombre d'entrées, taille totale et taux de compression vérifiés
 *   avant toute lecture, puis lecture du XML avec un compteur d'octets (les tailles
 *   annoncées dans l'archive peuvent mentir) ;
 * - XML : un DOCTYPE est refusé (un vrai DOCX n'en a jamais), ce qui écarte les
 *   entités externes (XXE) et les entités en cascade ; aucun accès réseau.
 * Le texte supprimé en mode révision (`w:delText`) n'est pas repris.
 */
class DocxExtractor implements TextExtractor
{
    private const DOCUMENT_PART = 'word/document.xml';

    /**
     * Le taux de compression n'est contrôlé qu'au-delà de cette taille : un petit
     * fichier très répétitif est normal.
     */
    private const RATIO_CHECK_MIN_BYTES = 1024 * 1024;

    private const READ_CHUNK_BYTES = 8192;

    public function extract(string $path): string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ExtractionException(ExtractionFailure::Corrupted, 'Le DOCX n’est pas une archive ZIP lisible.');
        }

        try {
            $this->assertArchiveIsSafe($zip);
            $xml = $this->readDocumentXml($zip);
        } catch (ErrorException $exception) {
            throw new ExtractionException(ExtractionFailure::Corrupted, 'Lecture de l’archive impossible : '.$exception->getMessage(), $exception);
        } finally {
            $zip->close();
        }

        // Word écrit toujours de l'UTF-8 : un autre encodage pourrait cacher un DOCTYPE à la recherche ci-dessous.
        if (preg_match('/\A(?:\xEF\xBB\xBF)?\s*</', $xml) !== 1 || str_contains($xml, "\0")) {
            throw new ExtractionException(ExtractionFailure::Corrupted, 'Le XML du document Word n’est pas en UTF-8.');
        }

        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new ExtractionException(ExtractionFailure::UnsafeArchive, 'Le XML du document déclare un DOCTYPE.');
        }

        return $this->textFromXml($xml);
    }

    private function assertArchiveIsSafe(ZipArchive $zip): void
    {
        $maxEntries = (int) config('documents.extraction.docx.max_entries');
        $maxTotalBytes = (int) config('documents.extraction.docx.max_uncompressed_bytes');
        $maxRatio = (int) config('documents.extraction.docx.max_compression_ratio');

        if ($zip->numFiles > $maxEntries) {
            throw new ExtractionException(ExtractionFailure::UnsafeArchive, "L’archive contient {$zip->numFiles} entrées.");
        }

        $totalBytes = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->statIndex($index);

            if ($entry === false) {
                throw new ExtractionException(ExtractionFailure::Corrupted, "Entrée {$index} illisible.");
            }

            $totalBytes += $entry['size'];

            if ($entry['size'] > self::RATIO_CHECK_MIN_BYTES && $entry['size'] > $entry['comp_size'] * $maxRatio) {
                throw new ExtractionException(ExtractionFailure::UnsafeArchive, "Taux de compression anormal pour l’entrée {$index}.");
            }
        }

        if ($totalBytes > $maxTotalBytes) {
            throw new ExtractionException(ExtractionFailure::UnsafeArchive, "L’archive annonce {$totalBytes} octets une fois décompressée.");
        }
    }

    private function readDocumentXml(ZipArchive $zip): string
    {
        $maxBytes = (int) config('documents.extraction.docx.max_document_xml_bytes');
        $stream = $zip->locateName(self::DOCUMENT_PART) !== false ? $zip->getStream(self::DOCUMENT_PART) : false;

        if ($stream === false) {
            throw new ExtractionException(ExtractionFailure::Corrupted, 'L’archive ne contient pas de document Word.');
        }

        $xml = '';

        try {
            while (! feof($stream)) {
                $chunk = fread($stream, self::READ_CHUNK_BYTES);

                if ($chunk === false) {
                    throw new ExtractionException(ExtractionFailure::Corrupted, 'Lecture du document Word interrompue.');
                }

                $xml .= $chunk;

                if (strlen($xml) > $maxBytes) {
                    throw new ExtractionException(ExtractionFailure::UnsafeArchive, 'Le document Word dépasse la taille autorisée une fois décompressé.');
                }
            }
        } finally {
            fclose($stream);
        }

        return $xml;
    }

    private function textFromXml(string $xml): string
    {
        $previousErrorMode = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $reader = XMLReader::fromString($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT);
            $text = (new DocxTextCollector)->collect($reader);
            $reader->close();

            if (libxml_get_errors() !== []) {
                throw new ExtractionException(ExtractionFailure::Corrupted, 'XML du document Word invalide : '.trim(libxml_get_errors()[0]->message));
            }

            return $text;
        } catch (ExtractionException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new ExtractionException(ExtractionFailure::Corrupted, 'XML du document Word illisible : '.$exception->getMessage(), $exception);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorMode);
        }
    }
}
