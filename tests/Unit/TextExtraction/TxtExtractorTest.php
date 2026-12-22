<?php

namespace Tests\Unit\TextExtraction;

use App\Services\TextExtraction\TxtExtractor;
use PHPUnit\Framework\TestCase;

class TxtExtractorTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/documents/';

    public function test_it_reads_utf8_text_as_is(): void
    {
        $text = (new TxtExtractor)->extract(self::FIXTURES.'procedure.txt');

        $this->assertStringContainsString('Procédure d\'accueil des nouveaux salariés.', $text);
    }

    public function test_it_converts_windows_1252_text_to_utf8(): void
    {
        $text = (new TxtExtractor)->extract(self::FIXTURES.'note-windows-1252.txt');

        $this->assertTrue(mb_check_encoding($text, 'UTF-8'));
        $this->assertStringContainsString('Note de service : congés d’été.', $text);
        $this->assertStringContainsString('120 € par personne, « tout compris »', $text);
        $this->assertStringContainsString('l’œuvre sociale', $text);
    }

    public function test_it_converts_iso_8859_1_text_to_utf8(): void
    {
        $text = (new TxtExtractor)->extract(self::FIXTURES.'reglement-iso-8859-1.txt');

        $this->assertTrue(mb_check_encoding($text, 'UTF-8'));
        $this->assertStringContainsString('Règlement intérieur', $text);
        $this->assertStringContainsString('côté réfectoire', $text);
    }

    public function test_it_drops_the_utf8_byte_order_mark(): void
    {
        $path = $this->temporaryFile("\xEF\xBB\xBFBonjour");

        $this->assertSame('Bonjour', (new TxtExtractor)->extract($path));
    }

    public function test_it_converts_utf16_text_with_a_byte_order_mark(): void
    {
        $path = $this->temporaryFile("\xFF\xFE".mb_convert_encoding('Été', 'UTF-16LE', 'UTF-8'));

        $this->assertSame('Été', (new TxtExtractor)->extract($path));
    }

    private function temporaryFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'txt');
        $this->assertIsString($path);
        file_put_contents($path, $contents);
        register_shutdown_function(static fn () => @unlink($path));

        return $path;
    }
}
