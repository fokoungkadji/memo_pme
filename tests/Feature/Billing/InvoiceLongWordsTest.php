<?php

namespace Tests\Feature\Billing;

use App\Services\EInvoice\InvoicePdfRenderer;
use App\Support\InvoiceData;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

/**
 * Un nom, une rue ou une adresse email sans espace ne doit pas sortir de la page (recette 23.5).
 */
class InvoiceLongWordsTest extends TestCase
{
    public function test_the_pdf_wraps_a_long_word_on_several_lines(): void
    {
        $stored = json_decode((string) file_get_contents(base_path('tests/Fixtures/invoices/legacy-invoice.json')), true, flags: JSON_THROW_ON_ERROR);
        $stored['customer']['name'] = str_repeat('W', 250);

        $pdf = app(InvoicePdfRenderer::class)->plain(InvoiceData::fromArray($stored));
        $text = (new Parser)->parseContent($pdf)->getText();

        preg_match_all('/W+/', $text, $runs);
        $this->assertSame(250, array_sum(array_map(strlen(...), $runs[0])));
        // Une demi-page ne tient pas plus d'une quarantaine de « W ».
        $this->assertLessThanOrEqual(45, max(array_map(strlen(...), $runs[0])));
    }
}
