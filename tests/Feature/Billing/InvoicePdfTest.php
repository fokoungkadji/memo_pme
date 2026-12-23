<?php

namespace Tests\Feature\Billing;

use App\Enums\PurchaseType;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class InvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    private function issueInvoice(string $name = 'Alice Martin', string $label = 'Pack de 200 requêtes'): Invoice
    {
        $this->travelTo('2026-12-23 10:00:00');
        $user = User::factory()->create(['name' => $name, 'email' => 'alice@example.test']);
        $purchase = Purchase::factory()->for($user)->create(['amount_cents' => 1490, 'label' => $label]);

        $invoice = app(InvoiceService::class)->issue($purchase);
        $this->assertNotNull($invoice);

        return $invoice;
    }

    private function pdfText(Invoice $invoice): string
    {
        $contents = Storage::disk((string) config('billing.invoices.disk'))->get((string) $invoice->pdf_path);

        return (new Parser)->parseContent((string) $contents)->getText();
    }

    public function test_the_pdf_is_stored_on_the_private_invoices_disk_with_a_server_generated_name(): void
    {
        $invoice = $this->issueInvoice();

        app(InvoiceService::class)->renderPdf($invoice);

        $path = (string) $invoice->fresh()?->pdf_path;
        $disk = Storage::disk((string) config('billing.invoices.disk'));

        $this->assertMatchesRegularExpression('#^2026/[0-9a-f-]{36}\.pdf$#', $path);
        $this->assertStringNotContainsString('MEMO', $path);
        $this->assertTrue($disk->exists($path));
        $this->assertStringStartsWith('%PDF', (string) $disk->get($path));
        $this->assertSame('private', config('filesystems.disks.invoices.visibility'));
        $this->assertArrayNotHasKey('url', config('filesystems.disks.invoices'));
    }

    public function test_the_pdf_shows_the_number_parties_line_totals_payment_method_and_the_demo_notice(): void
    {
        $invoice = $this->issueInvoice();

        app(InvoiceService::class)->renderPdf($invoice);
        $text = $this->pdfText($invoice->fresh() ?? $invoice);

        foreach ([
            'MEMO-2026-000001',
            '23/12/2026',
            'Mémo_PME',
            '12 rue de l’Exemple',
            'Date d’émission',
            'Alice Martin',
            'alice@example.test',
            'Pack de 200 requêtes',
            '12,42',
            '2,48',
            '14,90',
            '20 %',
            'Paiement simulé (démonstration)',
            'Document de démonstration, paiement simulé, sans valeur comptable',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text, "Absent du PDF : {$expected}");
        }
    }

    public function test_the_pdf_has_no_straight_apostrophe(): void
    {
        $invoice = $this->issueInvoice();

        app(InvoiceService::class)->renderPdf($invoice);

        $this->assertStringNotContainsString("'", $this->pdfText($invoice->fresh() ?? $invoice));
    }

    public function test_an_emoji_the_pdf_font_cannot_draw_becomes_a_neutral_character(): void
    {
        $invoice = $this->issueInvoice(name: 'Alice 😀 Martin 👨‍👩‍👧 🇫🇷', label: 'Pack ❤️ de 200 requêtes');

        app(InvoiceService::class)->renderPdf($invoice);
        $text = $this->pdfText($invoice->fresh() ?? $invoice);

        $this->assertStringContainsString('Alice ? Martin ? ?', $text);
        $this->assertStringContainsString('Pack ❤ de 200 requêtes', $text);
        $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FAFF}\x{FE0F}\x{200D}]/u', $text);
        // La copie figée garde le nom tel quel : seul l'affichage du PDF le remplace.
        $this->assertSame('Alice 😀 Martin 👨‍👩‍👧 🇫🇷', $invoice->invoiceData()->customerName);
    }

    public function test_a_subscription_invoice_shows_the_billed_period(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $user = User::factory()->create();
        $purchase = Purchase::factory()->for($user)->create([
            'type' => PurchaseType::Subscription,
            'label' => 'Abonnement mensuel',
            'amount_cents' => 1990,
            'paid_at' => now(),
            'expires_at' => now()->addMonthNoOverflow(),
        ]);

        $invoice = app(InvoiceService::class)->issue($purchase);
        $this->assertNotNull($invoice);
        app(InvoiceService::class)->renderPdf($invoice);

        $this->assertStringContainsString('Période : du 23/12/2026 au 23/01/2027', $this->pdfText($invoice->fresh() ?? $invoice));
    }

    public function test_a_credit_pack_invoice_has_no_period(): void
    {
        $invoice = $this->issueInvoice();

        app(InvoiceService::class)->renderPdf($invoice);

        $this->assertStringNotContainsString('Période', $this->pdfText($invoice->fresh() ?? $invoice));
    }

    public function test_the_pdf_follows_the_stored_copy_not_the_current_account(): void
    {
        $invoice = $this->issueInvoice();
        $invoice->purchase?->user?->forceFill(['name' => 'Alice Durand'])->save();

        app(InvoiceService::class)->renderPdf($invoice);
        $text = $this->pdfText($invoice->fresh() ?? $invoice);

        $this->assertStringContainsString('Alice Martin', $text);
        $this->assertStringNotContainsString('Alice Durand', $text);
    }

    public function test_html_in_the_customer_name_is_shown_as_text(): void
    {
        $invoice = $this->issueInvoice(name: '<b>Gras</b> & Cie');

        app(InvoiceService::class)->renderPdf($invoice);
        $text = $this->pdfText($invoice->fresh() ?? $invoice);

        $this->assertStringContainsString('<b>Gras</b> & Cie', $text);
    }

    public function test_rendering_again_rewrites_the_same_file(): void
    {
        $invoice = $this->issueInvoice();

        app(InvoiceService::class)->renderPdf($invoice);
        $firstPath = $invoice->fresh()?->pdf_path;
        app(InvoiceService::class)->renderPdf($invoice->fresh() ?? $invoice);

        $this->assertSame($firstPath, $invoice->fresh()?->pdf_path);
        $this->assertCount(1, Storage::disk((string) config('billing.invoices.disk'))->allFiles());
    }

    public function test_rendering_replaces_a_pdf_path_whose_file_is_missing(): void
    {
        $invoice = $this->issueInvoice();
        $invoice->forceFill(['pdf_path' => '2026/disparu.pdf'])->save();

        app(InvoiceService::class)->renderPdf($invoice);

        $disk = Storage::disk((string) config('billing.invoices.disk'));
        $this->assertTrue($disk->exists((string) $invoice->fresh()?->pdf_path));
    }
}
