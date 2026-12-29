<?php

namespace Tests\Feature\Billing;

use App\Enums\PaymentStatus;
use App\Exceptions\ImmutableInvoiceException;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class InvoiceServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): InvoiceService
    {
        return app(InvoiceService::class);
    }

    private function paidPurchase(?User $user = null, int $amountCents = 1490): Purchase
    {
        return Purchase::factory()
            ->for($user ?? User::factory()->create())
            ->create(['amount_cents' => $amountCents, 'label' => 'Pack de 200 requêtes']);
    }

    public function test_a_paid_purchase_gets_an_invoice_with_a_copy_of_its_data(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $user = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.test']);
        $purchase = $this->paidPurchase($user);

        $invoice = $this->service()->issue($purchase);

        $this->assertNotNull($invoice);
        $this->assertSame('MEMO-2026-000001', $invoice->number);
        $this->assertSame($purchase->id, $invoice->purchase_id);
        $this->assertSame(1242, $invoice->subtotal_cents);
        $this->assertSame(248, $invoice->vat_cents);
        $this->assertSame(1490, $invoice->total_cents);
        $this->assertSame(2000, $invoice->vat_rate_bp);
        $this->assertSame('EUR', $invoice->currency);
        $this->assertNull($invoice->pdf_path);
        $this->assertNull($invoice->emailed_at);
        $this->assertSame('Alice Martin', $invoice->invoiceData()->customerName);
        $this->assertSame('Pack de 200 requêtes', $invoice->invoiceData()->designation);
        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_a_failed_or_pending_purchase_gets_no_invoice(): void
    {
        foreach ([PaymentStatus::Failed, PaymentStatus::Pending, PaymentStatus::Refunded] as $status) {
            $purchase = Purchase::factory()->for(User::factory()->create())->create(['status' => $status, 'paid_at' => null]);

            $this->assertNull($this->service()->issue($purchase));
        }

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_sequences', 0);
    }

    public function test_a_purchase_without_account_gets_no_invoice(): void
    {
        $purchase = $this->paidPurchase();
        $purchase->forceFill(['user_id' => null])->save();

        $this->assertNull($this->service()->issue($purchase));
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_issuing_twice_returns_the_same_invoice_and_keeps_the_same_number(): void
    {
        $purchase = $this->paidPurchase();

        $first = $this->service()->issue($purchase);
        $second = $this->service()->issue($purchase->fresh());

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertTrue($first->is($second));
        $this->assertDatabaseCount('invoices', 1);
        $this->assertSame(1, DB::table('invoice_sequences')->value('last_number'));
    }

    public function test_numbers_are_continuous_and_unique(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $numbers = collect(range(1, 4))
            ->map(fn (): ?Invoice => $this->service()->issue($this->paidPurchase()))
            ->map(fn (?Invoice $invoice): ?string => $invoice?->number)
            ->all();

        $this->assertSame(['MEMO-2026-000001', 'MEMO-2026-000002', 'MEMO-2026-000003', 'MEMO-2026-000004'], $numbers);
    }

    public function test_numbering_restarts_at_one_each_year_in_the_display_timezone(): void
    {
        $this->travelTo('2026-12-31 22:30:00');
        $lastOf2026 = $this->service()->issue($this->paidPurchase());

        // 23:30 UTC le 31 décembre = minuit passé à Paris : déjà 2027.
        $this->travelTo('2026-12-31 23:30:00');
        $firstOf2027 = $this->service()->issue($this->paidPurchase());
        $second = $this->service()->issue($this->paidPurchase());

        $this->assertSame('MEMO-2026-000001', $lastOf2026?->number);
        $this->assertSame('MEMO-2027-000001', $firstOf2027?->number);
        $this->assertSame('MEMO-2027-000002', $second?->number);
    }

    public function test_a_failed_insertion_leaves_no_gap_in_the_numbers(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $this->assertSame('MEMO-2026-000001', $this->service()->issue($this->paidPurchase())?->number);

        Event::listen('eloquent.creating: '.Invoice::class, function (): never {
            throw new RuntimeException('Échec simulé');
        });

        try {
            $this->service()->issue($this->paidPurchase());
            $this->fail('Une exception était attendue.');
        } catch (RuntimeException) {
            // La transaction est annulée avec le compteur.
        }

        Event::forget('eloquent.creating: '.Invoice::class);

        $this->assertSame(1, DB::table('invoice_sequences')->value('last_number'));
        $this->assertSame('MEMO-2026-000002', $this->service()->issue($this->paidPurchase())?->number);
    }

    public function test_the_invoice_does_not_change_when_the_customer_or_the_prices_change(): void
    {
        $user = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.test']);
        $purchase = $this->paidPurchase($user);
        $invoice = $this->service()->issue($purchase);
        $this->assertNotNull($invoice);

        $user->forceFill(['name' => 'Alice Durand', 'email' => 'alice.durand@example.test'])->save();
        config([
            'billing.packs.pack-200.price_cents' => 9999,
            'billing.vat_rate_bp' => 1000,
            'billing.seller.name' => 'Autre société',
        ]);

        $reloaded = Invoice::query()->findOrFail($invoice->id);
        $data = $reloaded->invoiceData();

        $this->assertSame('Alice Martin', $data->customerName);
        $this->assertSame('alice@example.test', $data->customerEmail);
        $this->assertSame('Mémo_PME Démonstration (société fictive)', $data->sellerName);
        $this->assertSame(1490, $data->amounts->totalCents);
        $this->assertSame(2000, $data->amounts->vatRateBasisPoints);
        $this->assertSame(1490, $reloaded->total_cents);
    }

    public function test_an_issued_invoice_cannot_be_modified_except_for_its_files_and_email_date(): void
    {
        $invoice = $this->service()->issue($this->paidPurchase());
        $this->assertNotNull($invoice);

        foreach (['number' => 'MEMO-2026-999999', 'total_cents' => 1, 'vat_cents' => 1, 'subtotal_cents' => 1, 'currency' => 'USD', 'purchase_id' => 999] as $column => $value) {
            try {
                $invoice->forceFill([$column => $value])->save();
                $this->fail("La colonne {$column} aurait dû être protégée.");
            } catch (ImmutableInvoiceException) {
                $invoice->refresh();
            }
        }

        $invoice->forceFill(['data' => ['number' => 'autre']]);
        $this->expectException(ImmutableInvoiceException::class);
        $invoice->save();
    }

    public function test_the_pdf_path_and_the_email_date_can_be_set(): void
    {
        $invoice = $this->service()->issue($this->paidPurchase());
        $this->assertNotNull($invoice);

        $invoice->forceFill(['pdf_path' => '2026/abc.pdf', 'emailed_at' => now()])->save();

        $this->assertSame('2026/abc.pdf', $invoice->fresh()?->pdf_path);
        $this->assertNotNull($invoice->fresh()?->emailed_at);
    }
}
