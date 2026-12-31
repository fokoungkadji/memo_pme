<?php

namespace App\Enums;

/** Types de documents acceptés, reconnus par le contenu du fichier (DocumentTypeDetector). */
enum DocumentType: string
{
    case Txt = 'txt';
    case Pdf = 'pdf';
    case Docx = 'docx';
}
