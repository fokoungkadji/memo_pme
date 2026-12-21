<?php

namespace App\Support;

use App\Enums\DocumentType;
use finfo;
use ZipArchive;

/**
 * Reconnaît le type d'un document à partir de son contenu (libmagic), jamais
 * de son nom ni du type annoncé par le navigateur : un fichier texte renommé
 * en `.pdf` reste un fichier texte.
 */
class DocumentTypeDetector
{
    private const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    /**
     * Types que libmagic donne à un DOCX dont il ne reconnaît pas l'ordre des parties.
     */
    private const ZIP_MIMES = ['application/zip', 'application/octet-stream'];

    /**
     * Type du fichier, ou null s'il n'est ni un texte, ni un PDF, ni un DOCX
     * (ou s'il est vide ou illisible).
     */
    public function detect(string $path): ?DocumentType
    {
        if (! is_file($path) || ! is_readable($path) || filesize($path) === 0) {
            return null;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        return match (true) {
            $mime === 'text/plain' => DocumentType::Txt,
            $mime === 'application/pdf' => DocumentType::Pdf,
            $mime === self::DOCX_MIME => DocumentType::Docx,
            in_array($mime, self::ZIP_MIMES, true) && $this->isWordArchive($path) => DocumentType::Docx,
            default => null,
        };
    }

    /**
     * Un DOCX est une archive ZIP Open XML qui contient au moins le manifeste
     * des types et le corps du document Word.
     */
    private function isWordArchive(string $path): bool
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $isWord = $zip->locateName('[Content_Types].xml') !== false
            && $zip->locateName('word/document.xml') !== false;
        $zip->close();

        return $isWord;
    }
}
