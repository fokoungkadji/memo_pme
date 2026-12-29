<?php

namespace App\Services\EInvoice;

use App\Support\InvoiceData;
use App\Support\PdfText;
use Barryvdh\DomPDF\PDF;
use Closure;
use Dompdf\Adapter\CPDF;
use Dompdf\Dompdf;
use RuntimeException;

/**
 * Fabrique le PDF d'une facture depuis sa copie figée : PDF simple, ou Factur-X (PDF/A-3 avec le XML
 * CII joint). Les deux viennent de la même vue et s'affichent de la même façon.
 *
 * Le mode PDF/A de dompdf est « expérimental » : après toute mise à jour de dompdf, repasser veraPDF
 * et Mustang sur les cas types (docs/facturation.md, § 12).
 */
class InvoicePdfRenderer
{
    private const string FONT = 'DejaVu Sans';

    /** Nom imposé par Factur-X pour le fichier joint. */
    private const string ATTACHMENT_NAME = 'factur-x.xml';

    /**
     * Métadonnées Factur-X, avec la description de leur schéma exigée par PDF/A. Texte fixe : aucune
     * donnée de la facture n'y entre.
     */
    private const string FACTUR_X_METADATA = <<<'XMP'

        <rdf:Description xmlns:fx="urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#" rdf:about="">
        <fx:DocumentType>INVOICE</fx:DocumentType>
        <fx:DocumentFileName>factur-x.xml</fx:DocumentFileName>
        <fx:Version>1.0</fx:Version>
        <fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>
        </rdf:Description>
        <rdf:Description xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#" rdf:about="">
        <pdfaExtension:schemas><rdf:Bag><rdf:li rdf:parseType="Resource">
        <pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema>
        <pdfaSchema:namespaceURI>urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#</pdfaSchema:namespaceURI>
        <pdfaSchema:prefix>fx</pdfaSchema:prefix>
        <pdfaSchema:property><rdf:Seq>
        <rdf:li rdf:parseType="Resource"><pdfaProperty:name>DocumentFileName</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>name of the embedded XML invoice file</pdfaProperty:description></rdf:li>
        <rdf:li rdf:parseType="Resource"><pdfaProperty:name>DocumentType</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>type of the hybrid document</pdfaProperty:description></rdf:li>
        <rdf:li rdf:parseType="Resource"><pdfaProperty:name>Version</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>version of the Factur-X XML schema</pdfaProperty:description></rdf:li>
        <rdf:li rdf:parseType="Resource"><pdfaProperty:name>ConformanceLevel</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>conformance level of the embedded XML</pdfaProperty:description></rdf:li>
        </rdf:Seq></pdfaSchema:property>
        </rdf:li></rdf:Bag></pdfaExtension:schemas>
        </rdf:Description>
        XMP;

    public function plain(InvoiceData $invoice): string
    {
        return $this->document($invoice, isPdfA: false)->output();
    }

    public function facturX(InvoiceData $invoice, string $xml): string
    {
        $pdf = $this->document($invoice, isPdfA: true);
        $pdf->render();

        $canvas = $pdf->getDomPDF()->getCanvas();

        if (! $canvas instanceof CPDF || ! $canvas->get_cpdf()->pdfa) {
            throw new RuntimeException('Le mode PDF/A de dompdf n’est pas actif.');
        }

        // dompdf lit la pièce jointe sur le disque au moment d'écrire le PDF ; ce fichier temporaire,
        // lisible par le seul serveur, disparaît à sa fermeture.
        $file = tmpfile();

        if ($file === false || fwrite($file, $xml) !== strlen($xml)) {
            throw new RuntimeException('Fichier temporaire de la facture électronique impossible à écrire.');
        }

        $cpdf = $canvas->get_cpdf();
        $cpdf->setAdditionalXmpRdf(self::FACTUR_X_METADATA);
        $cpdf->addEmbeddedFile(
            stream_get_meta_data($file)['uri'],
            self::ATTACHMENT_NAME,
            'Facture électronique Factur-X',
            'text/xml',
            [$cpdf->catalogId => 'Alternative'],
        );

        try {
            return $pdf->output();
        } finally {
            fclose($file);
        }
    }

    private function document(InvoiceData $invoice, bool $isPdfA): PDF
    {
        /** @var PDF $pdf */
        $pdf = app('dompdf.wrapper');
        $dompdf = $pdf->setPaper('a4')->getDomPDF();

        // `PDF::setOption()` arriverait après la création du canevas, et le mode PDF/A serait ignoré sans
        // erreur : `Dompdf::setOptions()` recrée le canevas.
        $options = clone $dompdf->getOptions();
        $options->set([...$this->options(), 'isPdfAEnabled' => $isPdfA]);
        $dompdf->setOptions($options);

        $isDrawable = $this->isDrawable($dompdf);

        return $pdf->loadView('pdf.invoice', [
            'invoice' => $invoice,
            'wrapLongWords' => true,
            'text' => fn (string $text): string => PdfText::clean($text, $isDrawable),
        ]);
    }

    /**
     * Le même test que dompdf quand il choisit la police d'un caractère, en maigre et en gras.
     *
     * @return Closure(string): bool
     */
    private function isDrawable(Dompdf $dompdf): Closure
    {
        $fonts = array_map(
            fn (string $style): string => (string) $dompdf->getFontMetrics()->getFont(self::FONT, $style),
            ['normal', 'bold'],
        );

        return fn (string $character): bool => array_all(
            $fonts,
            fn (string $font): bool => $dompdf->getCanvas()->font_supports_char($font, $character),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'defaultFont' => self::FONT,
            // Sans cela, la police est embarquée en entier : près de 900 Ko par facture.
            'isFontSubsettingEnabled' => true,
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
        ];
    }
}
