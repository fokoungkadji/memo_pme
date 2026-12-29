<?php

namespace Tests\Feature\EInvoice;

/**
 * Lit les flux compressés d'un PDF : les métadonnées et le XML joint n'y sont pas en clair.
 */
trait ReadsFacturX
{
    /**
     * @return list<string>
     */
    private function pdfStreams(string $pdf): array
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $matches);

        return array_map(function (string $stream): string {
            $inflated = @gzuncompress($stream);

            return $inflated === false ? $stream : $inflated;
        }, $matches[1]);
    }

    private function assertFacturX(string $pdf, string $xml): void
    {
        $streams = $this->pdfStreams($pdf);

        $this->assertStringContainsString('/OutputIntents', $pdf);
        $this->assertStringContainsString('/AFRelationship /Alternative', $pdf);
        $this->assertStringContainsString('/Subtype /text#2Fxml', $pdf);
        $this->assertContains($xml, $streams, 'Le XML joint doit être exactement celui du disque.');

        $metadata = implode('', array_filter($streams, fn (string $stream): bool => str_contains($stream, '<x:xmpmeta')));
        $this->assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $metadata);
        $this->assertStringContainsString('<fx:DocumentFileName>factur-x.xml</fx:DocumentFileName>', $metadata);
        $this->assertStringContainsString('<fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>', $metadata);
        $document = new \DOMDocument;
        $this->assertTrue($document->loadXML($metadata), 'Métadonnées XMP mal formées.');
    }

    private function assertSimplePdf(string $pdf): void
    {
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringNotContainsString('/AFRelationship', $pdf);
        $this->assertStringNotContainsString('/OutputIntents', $pdf);
    }
}
