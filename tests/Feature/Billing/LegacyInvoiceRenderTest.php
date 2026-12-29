<?php

namespace Tests\Feature\Billing;

use App\Support\InvoiceData;
use Tests\TestCase;

/**
 * Une facture émise avant la tâche 23.2 doit se redessiner exactement comme avant (son PDF est
 * refait à partir de sa copie figée si le fichier est perdu). La référence HTML a été produite
 * avec le code d'avant cette tâche : ne pas la régénérer pour faire passer ce test.
 */
class LegacyInvoiceRenderTest extends TestCase
{
    public function test_an_invoice_issued_before_the_buyer_data_renders_exactly_as_before(): void
    {
        $stored = json_decode($this->fixture('legacy-invoice.json'), true, flags: JSON_THROW_ON_ERROR);

        $html = view('pdf.invoice', ['invoice' => InvoiceData::fromArray($stored)])->render();

        $this->assertSame(trim($this->fixture('legacy-invoice.html')), $this->normalize($html));
    }

    public function test_reading_an_old_invoice_does_not_add_anything_to_its_stored_copy(): void
    {
        $stored = json_decode($this->fixture('legacy-invoice.json'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame($stored, InvoiceData::fromArray($stored)->toArray());
    }

    private function normalize(string $html): string
    {
        return trim((string) preg_replace('/>\s+</', '><', (string) preg_replace('/\s+/', ' ', $html)));
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path('tests/Fixtures/invoices/'.$name));
    }
}
