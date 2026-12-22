<?php

namespace Tests\Unit\TextExtraction;

use App\Enums\ExtractionFailure;
use App\Services\TextExtraction\DocxExtractor;
use App\Services\TextExtraction\ExtractionException;
use Tests\TestCase;
use ZipArchive;

class DocxExtractorTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/documents/';

    private const WORD_NAMESPACE = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        array_map(static fn (string $path) => @unlink($path), $this->temporaryFiles);

        parent::tearDown();
    }

    public function test_it_keeps_headings_paragraphs_and_tables_in_document_order(): void
    {
        $text = app(DocxExtractor::class)->extract(self::FIXTURES.'rapport.docx');

        $this->assertSame(
            "Rapport d’activité 2026\n\n"
            ."Le chiffre d’affaires progresse de 12 %\u{00A0}cette année.\n\n"
            ."Responsable Claire\u{200B} Martin\nService commercial\n\n"
            ."Chiffres par trimestre\n\n"
            ."Trimestre | Ventes\nT1 | 40 000 € (estimation)\n\n"
            .'Fin du rapport.',
            $text,
        );
    }

    public function test_deleted_revisions_are_not_extracted(): void
    {
        $text = app(DocxExtractor::class)->extract(self::FIXTURES.'rapport.docx');

        $this->assertStringNotContainsString('SUPPRIMÉ', $text);
    }

    public function test_it_reads_a_simple_document(): void
    {
        $text = app(DocxExtractor::class)->extract(self::FIXTURES.'devis.docx');

        $this->assertSame('Devis n° 42 : installation du réseau.', $text);
    }

    public function test_the_text_of_a_text_box_is_extracted_only_once(): void
    {
        $textBox = '<w:txbxContent><w:p><w:r><w:t>Conditions générales</w:t></w:r></w:p></w:txbxContent>';
        $path = $this->docx(
            '<w:p><w:r><mc:AlternateContent xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006">'
            .'<mc:Choice Requires="wps"><w:drawing>'.$textBox.'</w:drawing></mc:Choice>'
            .'<mc:Fallback><w:pict>'.$textBox.'</w:pict></mc:Fallback>'
            .'</mc:AlternateContent></w:r></w:p><w:p><w:r><w:t>Suite</w:t></w:r></w:p>'
        );

        $this->assertSame("Conditions générales\n\nSuite", app(DocxExtractor::class)->extract($path));
    }

    public function test_it_reads_a_strict_open_xml_document(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://purl.oclc.org/ooxml/wordprocessingml/main">'
            .'<w:body><w:p><w:r><w:t>Document strict</w:t></w:r></w:p></w:body></w:document>';

        $this->assertSame('Document strict', app(DocxExtractor::class)->extract($this->docxWithDocumentXml($xml)));
    }

    public function test_a_document_that_expands_beyond_the_limit_is_refused(): void
    {
        config(['documents.extraction.docx.max_document_xml_bytes' => 100_000]);
        // Quelques kilo-octets compressés, plusieurs centaines de kilo-octets une fois décompressés.
        $path = $this->docx('<w:p><w:r><w:t>'.str_repeat('A', 500_000).'</w:t></w:r></w:p>');

        $this->assertExtractionFails($path, ExtractionFailure::UnsafeArchive);
    }

    public function test_an_archive_with_a_suspicious_compression_ratio_is_refused(): void
    {
        $path = $this->docx('<w:p><w:r><w:t>Court</w:t></w:r></w:p>', [
            'word/media/bombe.bin' => str_repeat("\0", 5_000_000),
        ]);

        $this->assertExtractionFails($path, ExtractionFailure::UnsafeArchive);
    }

    public function test_an_archive_with_too_many_entries_is_refused(): void
    {
        config(['documents.extraction.docx.max_entries' => 10]);
        $extra = [];
        for ($i = 0; $i < 20; $i++) {
            $extra["word/part{$i}.xml"] = '<a/>';
        }

        $this->assertExtractionFails($this->docx('<w:p/>', $extra), ExtractionFailure::UnsafeArchive);
    }

    public function test_an_archive_whose_total_size_is_too_large_is_refused(): void
    {
        config(['documents.extraction.docx.max_uncompressed_bytes' => 50_000]);
        $path = $this->docx('<w:p/>', ['word/media/image.bin' => random_bytes(60_000)]);

        $this->assertExtractionFails($path, ExtractionFailure::UnsafeArchive);
    }

    public function test_a_document_declaring_a_doctype_is_refused(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE w:document [<!ENTITY a "aaaaaaaaaa">]>'
            .'<w:document xmlns:w="'.self::WORD_NAMESPACE.'"><w:body><w:p><w:r><w:t>&a;</w:t></w:r></w:p></w:body></w:document>';

        $this->assertExtractionFails($this->docxWithDocumentXml($xml), ExtractionFailure::UnsafeArchive);
    }

    public function test_a_document_in_another_encoding_is_refused_before_parsing(): void
    {
        // Un DOCTYPE en UTF-16 échappe à une recherche d'octets : le XML doit être en UTF-8.
        $xml = '<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE w:document [<!ENTITY a "aaaa">]>'
            .'<w:document xmlns:w="'.self::WORD_NAMESPACE.'"><w:body><w:p><w:r><w:t>&a;</w:t></w:r></w:p></w:body></w:document>';
        $utf16 = "\xFF\xFE".mb_convert_encoding($xml, 'UTF-16LE', 'UTF-8');

        $this->assertExtractionFails($this->docxWithDocumentXml($utf16), ExtractionFailure::Corrupted);
    }

    public function test_a_file_that_is_not_a_zip_archive_is_reported_as_corrupted(): void
    {
        $this->assertExtractionFails(self::FIXTURES.'procedure.txt', ExtractionFailure::Corrupted);
    }

    public function test_an_archive_without_word_document_is_reported_as_corrupted(): void
    {
        $this->assertExtractionFails(self::FIXTURES.'archive.zip', ExtractionFailure::Corrupted);
    }

    public function test_malformed_xml_is_reported_as_corrupted(): void
    {
        $xml = '<w:document xmlns:w="'.self::WORD_NAMESPACE.'"><w:body><w:p><w:t>Texte';

        $this->assertExtractionFails($this->docxWithDocumentXml($xml), ExtractionFailure::Corrupted);
    }

    /**
     * @param  array<string, string>  $extraEntries
     */
    private function docx(string $body, array $extraEntries = []): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="'.self::WORD_NAMESPACE.'"><w:body>'.$body.'</w:body></w:document>';

        return $this->docxWithDocumentXml($xml, $extraEntries);
    }

    /**
     * @param  array<string, string>  $extraEntries
     */
    private function docxWithDocumentXml(string $documentXml, array $extraEntries = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $this->assertIsString($path);
        $this->temporaryFiles[] = $path;

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<Types/>');
        $zip->addFromString('word/document.xml', $documentXml);
        foreach ($extraEntries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $path;
    }

    private function assertExtractionFails(string $path, ExtractionFailure $expected): void
    {
        try {
            app(DocxExtractor::class)->extract($path);
            $this->fail('L’extraction aurait dû échouer.');
        } catch (ExtractionException $exception) {
            $this->assertSame($expected, $exception->failure);
        }
    }
}
