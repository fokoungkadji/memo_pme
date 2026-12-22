<?php

namespace App\Services\TextExtraction;

/**
 * Lit le texte d'un fichier d'un format donné (une classe par format).
 *
 * Le texte rendu est brut : TextExtractionService le nettoie ensuite. Un nouveau
 * format, ou l'OCR des PDF scannés, s'ajoute par une nouvelle implémentation.
 */
interface TextExtractor
{
    /**
     * @param  string  $path  chemin absolu du fichier sur le disque des documents
     *
     * @throws ExtractionException si le texte ne peut pas être lu
     */
    public function extract(string $path): string;
}
