<?php

namespace Tests\Unit\TextExtraction;

use App\Enums\ExtractionFailure;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\PdfExtractor;
use Tests\TestCase;

class PdfExtractorTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/documents/';

    public function test_it_reads_the_text_of_a_pdf(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'contrat.pdf');

        $this->assertStringContainsString('Contrat de maintenance 2026', $text);
    }

    public function test_a_pdf_that_only_contains_numbers_is_not_taken_for_a_scan(): void
    {
        $text = app(PdfExtractor::class)->extract(self::FIXTURES.'chiffres.pdf');

        $this->assertStringContainsString('2024', $text);
    }

    public function test_a_scanned_pdf_without_text_is_reported_as_such(): void
    {
        $this->assertExtractionFails('scan.pdf', ExtractionFailure::ScannedPdf);
    }

    public function test_a_corrupted_pdf_is_reported_as_corrupted(): void
    {
        $this->assertExtractionFails('corrompu.pdf', ExtractionFailure::Corrupted);
    }

    public function test_a_password_protected_pdf_is_reported_as_protected(): void
    {
        $this->assertExtractionFails('protege.pdf', ExtractionFailure::ProtectedPdf);
    }

    private function assertExtractionFails(string $fixture, ExtractionFailure $expected): void
    {
        try {
            app(PdfExtractor::class)->extract(self::FIXTURES.$fixture);
            $this->fail('L’extraction aurait dû échouer.');
        } catch (ExtractionException $exception) {
            $this->assertSame($expected, $exception->failure);
        }
    }
}
