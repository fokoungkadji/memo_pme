<?php

namespace Tests\Feature\EInvoice;

use App\Models\User;
use App\Services\EInvoice\CiiInvoiceWriter;
use App\Services\InvoiceService;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CiiFromIssuedInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_xml_reads_only_the_frozen_copy_of_the_invoice(): void
    {
        Queue::fake();
        $user = User::factory()->create(['name' => 'Alice Martin']);
        $purchases = app(PurchaseService::class);
        $purchase = $purchases->start($user, 'monthly');
        $purchases->complete($purchase);
        $invoice = app(InvoiceService::class)->issue($purchase->refresh());
        $this->assertNotNull($invoice);
        $writer = app(CiiInvoiceWriter::class);
        $before = $writer->write($invoice->refresh()->invoiceData());

        $user->forceFill(['name' => 'Autre Nom', 'billing_city' => 'Nantes', 'billing_company_name' => 'Autre SARL'])->save();
        config(['billing.seller.name' => 'Autre vendeur', 'billing.vat_rate_bp' => 550, 'billing.invoices.payment_means_code' => '10']);

        $this->assertSame($before, $writer->write($invoice->fresh()->invoiceData()));
        $this->assertStringContainsString('Alice Martin', $before);
    }
}
