<?php

namespace App\Enums;

enum DocumentType: string
{
    case Txt = 'txt';
    case Pdf = 'pdf';
    case Docx = 'docx';
}
