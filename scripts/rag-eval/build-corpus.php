<?php

/**
 * Fabrique les PDF et DOCX du corpus de démonstration (tâche 19.6) à partir des sources
 * Markdown simplifiées de demo/corpus/sources/.
 *
 * Aucune dépendance nouvelle : dompdf (déjà dans le projet) pour les PDF, ZipArchive pour les
 * DOCX (XML écrit à la main : titres, listes à puces et numérotées, tableaux, texte coupé en
 * plusieurs « runs » comme dans un vrai fichier Word), GD pour le PDF scanné (une image seule,
 * sans couche de texte).
 *
 * Format d'une source :
 *   format: pdf|docx|scan        (premières lignes, avec « title: » et « date: »)
 *   <ligne vide>
 *   # Titre, ## Sous-titre, ### Titre 3
 *   - puce            1. liste numérotée        | a | b |  (tableau : 1re ligne = en-têtes)
 *   texte courant, **gras** pris en charge
 *
 * Options des documents ajoutés à la tâche 25.2 (sans elles, le rendu reste celui d'avant) :
 *   mise-en-page: soignee        PDF : ni paragraphe, ni puce, ni tableau coupé entre deux pages (une
 *                                phrase coupée se retrouverait coupée dans le texte extrait) et un titre
 *                                reste avec le bloc suivant ; DOCX : chaque liste numérotée repart à 1.
 *   entete: texte                DOCX : en-tête de page Word (non lu par l'extracteur). Les PDF n'ont
 *                                volontairement aucun en-tête répété : il serait extrait à chaque page.
 *   ::saut::                     saut de page (avant une annexe).
 *
 * Les fichiers TXT du corpus s'écrivent directement dans demo/corpus/documents/.
 *
 * Usage : php scripts/rag-eval/build-corpus.php [--only=01-procedure]
 */

declare(strict_types=1);

use Dompdf\Dompdf;
use Dompdf\Options;

require __DIR__.'/../../vendor/autoload.php';

const FIXED_TIMESTAMP = '2026-01-01 00:00:00';

$root = dirname(__DIR__, 2).'/demo/corpus';
$only = null;

foreach ($argv as $argument) {
    if (str_starts_with($argument, '--only=')) {
        $only = substr($argument, 7);
    }
}

$files = glob($root.'/sources/*.md') ?: [];
sort($files);

foreach ($files as $file) {
    $name = basename($file, '.md');

    if ($only !== null && $name !== $only) {
        continue;
    }

    [$meta, $blocks] = parseSource((string) file_get_contents($file));
    $format = $meta['format'] ?? 'pdf';
    $target = $root.'/documents/'.$name.'.'.($format === 'docx' ? 'docx' : 'pdf');

    match ($format) {
        'docx' => writeDocx($target, $blocks, $meta),
        'scan' => writeScan($target, $blocks),
        default => writePdf($target, $blocks, $meta),
    };

    echo basename($target).' ('.number_format((int) filesize($target) / 1024, 1).' Ko)'.PHP_EOL;
}

/**
 * @return array{0: array<string, string>, 1: list<array<string, mixed>>}
 */
function parseSource(string $source): array
{
    $meta = [];
    $lines = preg_split('/\R/', trim($source)) ?: [];

    while ($lines !== [] && preg_match('/^(format|title|date|mise-en-page|entete):\s*(.+)$/', $lines[0], $found) === 1) {
        $meta[$found[1]] = trim($found[2]);
        array_shift($lines);
    }

    $blocks = [];
    $paragraph = [];
    $flush = function () use (&$blocks, &$paragraph): void {
        if ($paragraph !== []) {
            $blocks[] = ['type' => 'p', 'text' => implode(' ', $paragraph)];
            $paragraph = [];
        }
    };

    $count = count($lines);

    for ($i = 0; $i < $count; $i++) {
        $line = rtrim($lines[$i]);

        if ($line === '') {
            $flush();

            continue;
        }

        if ($line === '::saut::') {
            $flush();
            $blocks[] = ['type' => 'break'];
        } elseif (preg_match('/^(#{1,3})\s+(.+)$/', $line, $found) === 1) {
            $flush();
            $blocks[] = ['type' => 'h', 'level' => strlen($found[1]), 'text' => $found[2]];
        } elseif (preg_match('/^[-*]\s+(.+)$/', $line, $found) === 1) {
            $flush();
            $blocks[] = ['type' => 'li', 'ordered' => false, 'text' => $found[1]];
        } elseif (preg_match('/^\d+\.\s+(.+)$/', $line, $found) === 1) {
            $flush();
            $blocks[] = ['type' => 'li', 'ordered' => true, 'text' => $found[1]];
        } elseif (str_starts_with($line, '|')) {
            $flush();
            $rows = [];

            while ($i < $count && str_starts_with(rtrim($lines[$i]), '|')) {
                $row = trim(rtrim($lines[$i]), '|');

                if (preg_match('/^[\s|:-]+$/', $row) !== 1) {
                    $rows[] = array_map('trim', explode('|', $row));
                }

                $i++;
            }

            $i--;
            $blocks[] = ['type' => 'table', 'rows' => $rows];
        } else {
            $paragraph[] = trim($line);
        }
    }

    $flush();

    return [$meta, $blocks];
}

function inlineHtml(string $text): string
{
    $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    return (string) preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $escaped);
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @param  array<string, string>  $meta
 */
function writePdf(string $target, array $blocks, array $meta): void
{
    $html = '';
    $list = null;
    $careful = ($meta['mise-en-page'] ?? '') === 'soignee';
    $pendingHeadings = '';
    $listIsKept = false;

    foreach ($blocks as $block) {
        $isItem = $block['type'] === 'li';
        $tag = $isItem ? ($block['ordered'] ? 'ol' : 'ul') : null;

        if ($list !== null && $list !== $tag) {
            $html .= "</$list>".($listIsKept ? '</div>' : '');
            $list = null;
        }

        if ($isItem && $list === null) {
            // Un titre suivi d'une liste est enfermé avec elle.
            $listIsKept = $pendingHeadings !== '';
            $html .= ($listIsKept ? '<div class="keep">' : '').$pendingHeadings."<$tag>";
            $pendingHeadings = '';
            $list = $tag;
        }

        $rendered = match ($block['type']) {
            'h' => '<h'.$block['level'].'>'.inlineHtml($block['text']).'</h'.$block['level'].'>',
            'li' => '<li>'.inlineHtml($block['text']).'</li>',
            'table' => tableHtml($block['rows']),
            'break' => '<div style="page-break-before: always"></div>',
            default => '<p>'.inlineHtml($block['text']).'</p>',
        };

        // dompdf ignore « page-break-after: avoid » : les titres sont gardés de côté, puis enfermés
        // avec le bloc suivant dans un bloc insécable.
        if ($careful && $block['type'] === 'h') {
            $pendingHeadings .= $rendered;
        } elseif ($pendingHeadings !== '' && ! $isItem) {
            $html .= '<div class="keep">'.$pendingHeadings.$rendered.'</div>';
            $pendingHeadings = '';
        } else {
            $html .= $pendingHeadings.$rendered;
            $pendingHeadings = '';
        }
    }

    if ($list !== null) {
        $html .= "</$list>".($listIsKept ? '</div>' : '');
    }

    $html .= $pendingHeadings;

    $css = '@page { margin: 2cm 2cm 2.2cm 2cm; } body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; line-height: 1.45; color: #111; }'
        .' h1 { font-size: 16pt; margin: 0 0 8pt; } h2 { font-size: 12pt; margin: 14pt 0 4pt; } h3 { font-size: 10.5pt; margin: 10pt 0 3pt; }'
        .' p { margin: 0 0 6pt; } ul, ol { margin: 0 0 6pt 16pt; padding: 0; } li { margin-bottom: 2pt; }'
        .' table { border-collapse: collapse; width: 100%; margin: 4pt 0 8pt; } th, td { padding: 3pt 5pt; text-align: left; vertical-align: top; }'
        .' table.ruled th, table.ruled td { border: 0.6pt solid #555; } table.ruled th { background: #e8e8e8; }'
        .($careful ? ' p, li, table, .keep { page-break-inside: avoid; }' : '');

    $options = new Options;
    $options->set('isFontSubsettingEnabled', true);
    $options->set('isRemoteEnabled', false);

    $dompdf = new Dompdf($options);
    $dompdf->addInfo('Title', $meta['title'] ?? basename($target));
    $dompdf->addInfo('Creator', 'Mémo_PME corpus de démonstration');
    $dompdf->addInfo('CreationDate', 'D:20260101000000+00\'00\'');
    $dompdf->setPaper('A4');
    $dompdf->loadHtml('<html><head><meta charset="utf-8"><style>'.$css.'</style></head><body>'.$html.'</body></html>');
    $dompdf->render();

    file_put_contents($target, $dompdf->output());
}

/**
 * @param  list<list<string>>  $rows
 */
function tableHtml(array $rows): string
{
    // Un tableau dont la première cellule d'en-tête est « ~ » est rendu sans bordures (cas de
    // PDF dont le tableau ne se voit que par l'alignement des colonnes).
    $plain = ($rows[0][0] ?? '') === '~';

    if ($plain) {
        $rows[0][0] = '';
    }

    $html = '<table class="'.($plain ? 'plain' : 'ruled').'">';

    foreach ($rows as $index => $row) {
        $cell = $index === 0 ? 'th' : 'td';
        $html .= '<tr>'.implode('', array_map(fn (string $text): string => "<$cell>".inlineHtml($text)."</$cell>", $row)).'</tr>';
    }

    return $html.'</table>';
}

/**
 * @param  list<array<string, mixed>>  $blocks
 * @param  array<string, string>  $meta
 */
function writeDocx(string $target, array $blocks, array $meta): void
{
    $body = '';
    $careful = ($meta['mise-en-page'] ?? '') === 'soignee';
    $header = $meta['entete'] ?? '';
    $orderedLists = 0;
    $previousOrdered = false;

    foreach ($blocks as $block) {
        $isOrdered = $block['type'] === 'li' && $block['ordered'];
        $orderedLists += $isOrdered && ! $previousOrdered ? 1 : 0;
        $previousOrdered = $isOrdered;
        // Sans « mise-en-page », toutes les listes numérotées partagent le même compteur (comme avant).
        $orderedNumber = $careful ? $orderedLists + 2 : 2;

        $body .= match ($block['type']) {
            'h' => '<w:p><w:pPr><w:pStyle w:val="Heading'.$block['level'].'"/></w:pPr>'.runs($block['text']).'</w:p>',
            'li' => '<w:p><w:pPr><w:pStyle w:val="ListParagraph"/><w:numPr><w:ilvl w:val="0"/><w:numId w:val="'.($block['ordered'] ? $orderedNumber : 1).'"/></w:numPr></w:pPr>'.runs($block['text']).'</w:p>',
            'table' => docxTable($block['rows']),
            'break' => '<w:p><w:r><w:br w:type="page"/></w:r></w:p>',
            default => '<w:p>'.runs($block['text']).'</w:p>',
        };
    }

    $ns = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    $restarts = '';

    for ($list = 1; $careful && $list <= $orderedLists; $list++) {
        $restarts .= '<w:num w:numId="'.($list + 2).'"><w:abstractNumId w:val="1"/><w:lvlOverride w:ilvl="0"><w:startOverride w:val="1"/></w:lvlOverride></w:num>';
    }

    $headerReference = $header === '' ? '' : '<w:headerReference w:type="default" r:id="rId3"/>';
    $relationships = 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';

    $parts = [
        '[Content_Types].xml' => $xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'<Override PartName="/word/numbering.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.numbering+xml"/>'
            .($header === '' ? '' : '<Override PartName="/word/header1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml"/>')
            .'</Types>',
        '_rels/.rels' => $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
        'word/_rels/document.xml.rels' => $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/numbering" Target="numbering.xml"/>'
            .($header === '' ? '' : '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/header" Target="header1.xml"/>')
            .'</Relationships>',
        'word/document.xml' => $xml."<w:document $ns".($header === '' ? '' : ' '.$relationships)."><w:body>$body<w:sectPr>$headerReference<w:pgSz w:w=\"11906\" w:h=\"16838\"/><w:pgMar w:top=\"1134\" w:right=\"1134\" w:bottom=\"1134\" w:left=\"1134\" w:header=\"708\" w:footer=\"708\" w:gutter=\"0\"/></w:sectPr></w:body></w:document>",
        'word/styles.xml' => $xml."<w:styles $ns>"
            .'<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="22"/></w:rPr></w:rPrDefault></w:docDefaults>'
            .'<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:sz w:val="36"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:sz w:val="28"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="Heading3"><w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="2"/></w:pPr><w:rPr><w:b/><w:sz w:val="24"/></w:rPr></w:style>'
            .'<w:style w:type="paragraph" w:styleId="ListParagraph"><w:name w:val="List Paragraph"/><w:basedOn w:val="Normal"/><w:pPr><w:ind w:left="720"/></w:pPr></w:style>'
            .'</w:styles>',
        'word/numbering.xml' => $xml."<w:numbering $ns>"
            .'<w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="bullet"/><w:lvlText w:val="•"/><w:pPr><w:ind w:left="720" w:hanging="360"/></w:pPr></w:lvl></w:abstractNum>'
            .'<w:abstractNum w:abstractNumId="1"><w:lvl w:ilvl="0"><w:start w:val="1"/><w:numFmt w:val="decimal"/><w:lvlText w:val="%1."/><w:pPr><w:ind w:left="720" w:hanging="360"/></w:pPr></w:lvl></w:abstractNum>'
            .'<w:num w:numId="1"><w:abstractNumId w:val="0"/></w:num><w:num w:numId="2"><w:abstractNumId w:val="1"/></w:num>'
            .$restarts
            .'</w:numbering>',
    ];

    if ($header !== '') {
        $parts['word/header1.xml'] = $xml."<w:hdr $ns><w:p><w:pPr><w:jc w:val=\"right\"/></w:pPr><w:r><w:rPr><w:sz w:val=\"16\"/></w:rPr><w:t>"
            .htmlspecialchars($header, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</w:t></w:r></w:p></w:hdr>';
    }

    @unlink($target);
    $zip = new ZipArchive;
    $zip->open($target, ZipArchive::CREATE);

    foreach ($parts as $path => $content) {
        $zip->addFromString($path, $content);
        $zip->setMtimeName($path, (int) strtotime(FIXED_TIMESTAMP));
    }

    $zip->close();
}

/**
 * Texte en plusieurs runs : le gras en coupe un, et chaque phrase longue est aussi coupée
 * en deux runs (un vrai fichier Word le fait souvent, par exemple après une correction).
 */
function runs(string $text): string
{
    $out = '';

    foreach (preg_split('/(\*\*.+?\*\*)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
        $bold = str_starts_with($part, '**');
        $plain = $bold ? substr($part, 2, -2) : $part;
        $pieces = [$plain];

        if (! $bold && mb_strlen($plain) > 60) {
            $cut = (int) mb_strpos($plain, ' ', 30);
            $pieces = [mb_substr($plain, 0, $cut), mb_substr($plain, $cut)];
        }

        foreach ($pieces as $piece) {
            $out .= '<w:r>'.($bold ? '<w:rPr><w:b/></w:rPr>' : '').'<w:t xml:space="preserve">'
                .htmlspecialchars($piece, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</w:t></w:r>';
        }
    }

    return $out;
}

/**
 * @param  list<list<string>>  $rows
 */
function docxTable(array $rows): string
{
    $borders = '';

    foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $side) {
        $borders .= '<w:'.$side.' w:val="single" w:sz="4" w:space="0" w:color="555555"/>';
    }

    $xml = '<w:tbl><w:tblPr><w:tblW w:w="5000" w:type="pct"/><w:tblBorders>'.$borders.'</w:tblBorders></w:tblPr>';

    foreach ($rows as $index => $row) {
        $xml .= '<w:tr>';

        foreach ($row as $cell) {
            $text = $index === 0 ? '**'.$cell.'**' : $cell;
            $xml .= '<w:tc><w:tcPr><w:tcW w:w="0" w:type="auto"/></w:tcPr><w:p>'.runs($text).'</w:p></w:tc>';
        }

        $xml .= '</w:tr>';
    }

    return $xml.'</w:tbl>';
}

/**
 * Un courrier « scanné » : le texte est dessiné dans une image (légèrement inclinée, bruitée),
 * puis l'image seule est mise dans un PDF. Aucune couche de texte : l'extraction doit échouer.
 *
 * @param  list<array<string, mixed>>  $blocks
 */
function writeScan(string $target, array $blocks): void
{
    $width = 1240;
    $height = 1754;
    $font = '/usr/share/fonts/TTF/DejaVuSans.ttf';
    $bold = '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf';

    $image = imagecreatetruecolor($width, $height);
    $paper = (int) imagecolorallocate($image, 247, 246, 242);
    imagefill($image, 0, 0, $paper);
    $ink = (int) imagecolorallocate($image, 38, 38, 44);
    $y = 150;

    foreach ($blocks as $block) {
        $isHeading = $block['type'] === 'h';
        $face = $isHeading ? $bold : $font;
        $size = $isHeading ? 30 : 22;
        $maxWidth = $width - 220;
        $line = '';

        foreach (explode(' ', (string) preg_replace('/\*\*/', '', (string) ($block['text'] ?? ''))) as $word) {
            $try = trim($line.' '.$word);
            $box = imagettfbbox($size, 0, $face, $try);

            if ($box !== false && $maxWidth < $box[2] - $box[0] && $line !== '') {
                imagettftext($image, $size, 0, 110, $y, $ink, $face, $line);
                $y += (int) ($size * 1.9);
                $line = $word;
            } else {
                $line = $try;
            }
        }

        imagettftext($image, $size, 0, 110, $y, $ink, $face, $line);
        $y += (int) ($size * 2.6);
    }

    mt_srand(7);

    for ($i = 0; $i < 9000; $i++) {
        $grey = mt_rand(150, 215);
        imagesetpixel($image, mt_rand(0, $width - 1), mt_rand(0, $height - 1), (int) imagecolorallocate($image, $grey, $grey, $grey));
    }

    $rotated = imagerotate($image, -0.6, $paper);
    ob_start();
    imagejpeg($rotated === false ? $image : $rotated, null, 55);
    $jpeg = (string) ob_get_clean();

    $options = new Options;
    $options->set('isRemoteEnabled', false);
    $dompdf = new Dompdf($options);
    $dompdf->addInfo('Title', 'Scan');
    $dompdf->addInfo('Creator', 'Scanner');
    $dompdf->addInfo('CreationDate', 'D:20260101000000+00\'00\'');
    $dompdf->setPaper('A4');
    $dompdf->loadHtml('<html><body style="margin:0"><img src="data:image/jpeg;base64,'.base64_encode($jpeg).'" style="width:100%"></body></html>');
    $dompdf->render();

    file_put_contents($target, $dompdf->output());
}
