<?php

namespace Tests\Feature\Billing;

use App\Enums\PaymentStatus;
use App\Jobs\GenerateInvoice;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\EInvoice\CiiInvoiceWriter;
use App\Services\InvoiceService;
use App\Services\PurchaseService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class GenerateMissingInvoicesCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Achat payé il y a une heure, sans que l'événement ait fait son travail (file en panne).
     */
    private function oldPaidPurchase(?User $user = null): Purchase
    {
        return Purchase::factory()->for($user ?? User::factory()->create())->create(['paid_at' => now()->subHour()]);
    }

    /**
     * Achat passé par le site : acheteur figé, facture Factur-X, XML et email.
     */
    private function completedPurchase(): Purchase
    {
        $purchase = app(PurchaseService::class)->start(User::factory()->create(), 'pack-200');
        app(PurchaseService::class)->complete($purchase);
        $this->travel(1)->hours();

        return $purchase;
    }

    /**
     * @return list<Email>
     */
    private function sentEmails(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()
            ->map(fn ($sent): Email => $sent->getOriginalMessage())
            ->values()
            ->all();
    }

    public function test_it_creates_the_missing_invoice_with_its_pdf_and_email(): void
    {
        $purchase = $this->oldPaidPurchase();

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        $invoice = Invoice::query()->where('purchase_id', $purchase->id)->first();
        $this->assertNotNull($invoice);
        $this->assertNotNull($invoice->pdf_path);
        $this->assertNotNull($invoice->emailed_at);
        $this->assertCount(1, $this->sentEmails());
    }

    public function test_it_completes_an_invoice_that_has_no_pdf(): void
    {
        $purchase = $this->oldPaidPurchase();
        $invoice = app(InvoiceService::class)->issue($purchase);
        $this->assertNotNull($invoice);
        $this->assertNull($invoice->pdf_path);

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        $this->assertNotNull($invoice->fresh()?->pdf_path);
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_it_sends_the_email_that_never_left(): void
    {
        $purchase = $this->oldPaidPurchase();
        $invoice = app(InvoiceService::class)->issue($purchase);
        $this->assertNotNull($invoice);
        app(InvoiceService::class)->renderPdf($invoice);
        $number = $invoice->number;

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        $this->assertCount(1, $this->sentEmails());
        $this->assertSame($number, $invoice->fresh()?->number);
        $this->assertNotNull($invoice->fresh()?->emailed_at);
    }

    public function test_it_leaves_unpaid_purchases_and_purchases_without_account_alone(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->for($user)->create(['status' => PaymentStatus::Pending, 'paid_at' => null]);
        Purchase::factory()->for($user)->create(['status' => PaymentStatus::Failed, 'paid_at' => null]);
        $orphan = $this->oldPaidPurchase();
        $orphan->forceFill(['user_id' => null])->save();

        $this->artisan('billing:generate-missing-invoices')
            ->expectsOutputToContain('Aucune facture à générer')
            ->assertSuccessful();

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_it_leaves_alone_a_purchase_paid_a_moment_ago_whose_job_may_still_be_running(): void
    {
        Purchase::factory()->for(User::factory()->create())->create(['paid_at' => now()->subMinute()]);

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        $this->assertDatabaseCount('invoices', 0);

        $this->artisan('billing:generate-missing-invoices', ['--grace' => 0])->assertSuccessful();

        $this->assertDatabaseCount('invoices', 1);
    }

    public function test_it_does_nothing_when_everything_is_in_order(): void
    {
        Queue::fake();
        $purchase = $this->oldPaidPurchase();
        $invoice = app(InvoiceService::class)->issue($purchase);
        $this->assertNotNull($invoice);
        app(InvoiceService::class)->renderPdf($invoice);
        $invoice->forceFill(['emailed_at' => now()])->save();

        $this->artisan('billing:generate-missing-invoices')
            ->expectsOutputToContain('Aucune facture à générer')
            ->assertSuccessful();

        Queue::assertNothingPushed();
    }

    public function test_it_queues_one_job_per_purchase_without_running_them_by_default_on_a_real_queue(): void
    {
        Queue::fake();
        $first = $this->oldPaidPurchase();
        $second = $this->oldPaidPurchase();

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        Queue::assertPushed(GenerateInvoice::class, 2);
        Queue::assertPushed(GenerateInvoice::class, fn (GenerateInvoice $job): bool => $job->purchase->is($first));
        Queue::assertPushed(GenerateInvoice::class, fn (GenerateInvoice $job): bool => $job->purchase->is($second));
    }

    public function test_the_sync_option_reports_a_failure_and_goes_on_with_the_next_purchase(): void
    {
        $this->oldPaidPurchase();
        $this->app->bind('dompdf.wrapper', fn () => throw new RuntimeException('Échec simulé du PDF'));

        $this->artisan('billing:generate-missing-invoices', ['--sync' => true])
            ->expectsOutputToContain('1 facture en échec')
            ->assertFailed();
    }

    public function test_it_is_scheduled_every_ten_minutes(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'billing:generate-missing-invoices'));

        $this->assertNotNull($event, 'La commande n’est pas planifiée.');
        $this->assertSame('*/10 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_it_rebuilds_the_files_that_were_lost_without_sending_a_second_email(): void
    {
        $purchase = $this->completedPurchase();
        $invoice = Invoice::query()->where('purchase_id', $purchase->id)->sole();
        $disk = app(InvoiceService::class)->disk();
        $this->assertNotNull($invoice->pdf_path);
        $this->assertNotNull($invoice->xml_path);
        $disk->delete([$invoice->pdf_path, $invoice->xml_path]);

        $this->artisan('billing:generate-missing-invoices')
            ->expectsOutputToContain('1 facture aux fichiers refaits')
            ->assertSuccessful();

        $disk->assertExists([$invoice->pdf_path, $invoice->xml_path]);
        $this->assertSame($invoice->pdf_path, $invoice->fresh()?->pdf_path);
        $this->assertCount(1, $this->sentEmails());
    }

    public function test_it_rebuilds_the_lost_pdf_of_a_deleted_account(): void
    {
        $purchase = $this->completedPurchase();
        $invoice = Invoice::query()->where('purchase_id', $purchase->id)->sole();
        $purchase->forceFill(['user_id' => null])->save();
        app(InvoiceService::class)->disk()->delete((string) $invoice->pdf_path);

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        app(InvoiceService::class)->disk()->assertExists((string) $invoice->pdf_path);
    }

    public function test_the_lost_pdf_comes_back_even_when_the_lost_xml_cannot_be_written_again(): void
    {
        $purchase = $this->completedPurchase();
        $invoice = Invoice::query()->where('purchase_id', $purchase->id)->sole();
        $disk = app(InvoiceService::class)->disk();
        $disk->delete([(string) $invoice->pdf_path, (string) $invoice->xml_path]);
        $this->mock(CiiInvoiceWriter::class)->shouldReceive('write')->andThrow(new RuntimeException('Échec simulé du XML'));

        $this->artisan('billing:generate-missing-invoices')->assertFailed();

        $disk->assertExists((string) $invoice->pdf_path);
        $disk->assertMissing((string) $invoice->xml_path);
    }
}
