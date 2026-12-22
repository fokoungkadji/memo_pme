<?php

namespace Tests\Unit\TextExtraction;

use App\Enums\DocumentType;
use App\Enums\ExtractionFailure;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\TextExtractionService;
use Tests\TestCase;

class TextExtractionServiceTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/documents/';

    public function test_it_extracts_and_cleans_the_text_of_each_format(): void
    {
        $service = app(TextExtractionService::class);

        $this->assertStringContainsString('Contrat de maintenance 2026', $service->extract(DocumentType::Pdf, self::FIXTURES.'contrat.pdf')->text);
        $this->assertSame('Devis n° 42 : installation du réseau.', $service->extract(DocumentType::Docx, self::FIXTURES.'devis.docx')->text);

        $txt = $service->extract(DocumentType::Txt, self::FIXTURES.'note-windows-1252.txt');
        $this->assertStringStartsWith("Note de service : congés d’été.\n\nLes salariés", $txt->text);
    }

    public function test_the_cleaned_docx_text_has_no_invisible_characters_and_counts_its_words(): void
    {
        $extracted = app(TextExtractionService::class)->extract(DocumentType::Docx, self::FIXTURES.'rapport.docx');

        $this->assertStringContainsString("progresse de 12 % cette année.\n\nResponsable Claire Martin\nService commercial", $extracted->text);
        $this->assertSame(28, $extracted->wordCount);
    }

    public function test_a_document_without_any_letter_fails_with_no_text(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'txt');
        $this->assertIsString($path);
        file_put_contents($path, " \n\t … \n");

        try {
            app(TextExtractionService::class)->extract(DocumentType::Txt, $path);
            $this->fail('L’extraction aurait dû échouer.');
        } catch (ExtractionException $exception) {
            $this->assertSame(ExtractionFailure::NoText, $exception->failure);
        } finally {
            @unlink($path);
        }
    }

    public function test_a_text_longer_than_the_limit_fails_instead_of_being_cut(): void
    {
        config(['documents.extraction.max_text_characters' => 20]);

        try {
            app(TextExtractionService::class)->extract(DocumentType::Txt, self::FIXTURES.'procedure.txt');
            $this->fail('L’extraction aurait dû échouer.');
        } catch (ExtractionException $exception) {
            $this->assertSame(ExtractionFailure::TooMuchText, $exception->failure);
        }
    }

    public function test_a_missing_file_fails_without_exposing_its_path(): void
    {
        try {
            app(TextExtractionService::class)->extract(DocumentType::Txt, self::FIXTURES.'absent.txt');
            $this->fail('L’extraction aurait dû échouer.');
        } catch (ExtractionException $exception) {
            $this->assertSame(ExtractionFailure::Unknown, $exception->failure);
        }
    }
}
