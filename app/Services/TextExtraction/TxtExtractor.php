<?php

namespace App\Services\TextExtraction;

use App\Enums\ExtractionFailure;

/**
 * Fichier texte : tout est converti en UTF-8.
 *
 * Un texte qui n'est pas de l'UTF-8 valide est lu comme du Windows-1252. Ce jeu
 * contient ISO-8859-1 pour tous les caractères imprimables (seuls les octets
 * 0x80 à 0x9F diffèrent, et ce sont des caractères de contrôle en ISO-8859-1) :
 * une seule conversion couvre les deux encodages courants des fichiers Windows.
 */
class TxtExtractor implements TextExtractor
{
    private const UTF8_BOM = "\xEF\xBB\xBF";

    private const UTF16_LE_BOM = "\xFF\xFE";

    private const UTF16_BE_BOM = "\xFE\xFF";

    public function extract(string $path): string
    {
        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new ExtractionException(ExtractionFailure::Unknown, 'Lecture du fichier texte impossible.');
        }

        return match (true) {
            str_starts_with($contents, self::UTF8_BOM) => substr($contents, strlen(self::UTF8_BOM)),
            str_starts_with($contents, self::UTF16_LE_BOM) => mb_convert_encoding(substr($contents, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($contents, self::UTF16_BE_BOM) => mb_convert_encoding(substr($contents, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($contents, 'UTF-8') => $contents,
            default => mb_convert_encoding($contents, 'UTF-8', 'Windows-1252'),
        };
    }
}
