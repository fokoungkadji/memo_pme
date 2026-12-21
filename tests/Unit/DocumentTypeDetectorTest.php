<?php

namespace Tests\Unit;

use App\Enums\DocumentType;
use App\Support\DocumentTypeDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class DocumentTypeDetectorTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/documents/';

    /**
     * @return array<string, array{string, DocumentType}>
     */
    public static function supportedFiles(): array
    {
        return [
            'texte' => ['procedure.txt', DocumentType::Txt],
            'pdf' => ['contrat.pdf', DocumentType::Pdf],
            'docx' => ['devis.docx', DocumentType::Docx],
        ];
    }

    #[DataProvider('supportedFiles')]
    public function test_it_recognises_supported_files_from_their_content(string $fixture, DocumentType $expected): void
    {
        $this->assertSame($expected, (new DocumentTypeDetector)->detect(self::FIXTURES.$fixture));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsupportedFiles(): array
    {
        return [
            'image' => ['image.png'],
            'archive zip ordinaire' => ['archive.zip'],
        ];
    }

    #[DataProvider('unsupportedFiles')]
    public function test_it_rejects_other_files(string $fixture): void
    {
        $this->assertNull((new DocumentTypeDetector)->detect(self::FIXTURES.$fixture));
    }

    public function test_it_rejects_an_empty_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'vide');
        $this->assertIsString($path);

        try {
            $this->assertNull((new DocumentTypeDetector)->detect($path));
        } finally {
            unlink($path);
        }
    }

    public function test_it_rejects_a_missing_file(): void
    {
        $this->assertNull((new DocumentTypeDetector)->detect(self::FIXTURES.'absent.pdf'));
    }

    /**
     * Certains logiciels écrivent les parties du DOCX dans un autre ordre :
     * libmagic n'y voit alors qu'une archive ZIP. Le contenu Word est vérifié.
     */
    public function test_it_recognises_a_docx_that_libmagic_only_sees_as_a_zip(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $this->assertIsString($path);
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"/>');
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->close();

        try {
            $this->assertSame(DocumentType::Docx, (new DocumentTypeDetector)->detect($path));
        } finally {
            unlink($path);
        }
    }
}
