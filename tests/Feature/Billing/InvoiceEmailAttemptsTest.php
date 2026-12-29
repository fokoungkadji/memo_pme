<?php

namespace Tests\Feature\Billing;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Jobs\GenerateInvoice;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

class InvoiceEmailAttemptsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Une facture avec son PDF, dont l'envoi par email échoue à chaque essai.
     */
    private function invoiceWithBrokenMailer(): Invoice
    {
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new RuntimeException('SMTP indisponible');
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
        Mail::purge('broken');

        $purchase = Purchase::factory()->for(User::factory()->create())->create(['paid_at' => now()->subHour()]);
        $service = app(InvoiceService::class);
        $invoice = $service->issue($purchase);
        $this->assertNotNull($invoice);
        $service->renderPdf($invoice);

        return $invoice->refresh();
    }

    public function test_a_failed_send_is_counted_and_raises_the_error_for_the_retry(): void
    {
        $invoice = $this->invoiceWithBrokenMailer();

        try {
            app(InvoiceService::class)->sendEmail($invoice);
            $this->fail('Une exception était attendue.');
        } catch (RuntimeException $exception) {
            $this->assertSame('SMTP indisponible', $exception->getMessage());
        }

        $invoice->refresh();
        $this->assertSame(1, $invoice->email_attempts);
        $this->assertNull($invoice->emailed_at);
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::InvoiceEmailAbandoned->value)->count());
    }

    public function test_the_last_attempt_stops_with_a_clear_log_and_an_admin_journal_line(): void
    {
        Log::spy();
        config(['billing.invoices.email_max_attempts' => 2]);
        $invoice = $this->invoiceWithBrokenMailer();
        $service = app(InvoiceService::class);

        try {
            $service->sendEmail($invoice->refresh());
        } catch (RuntimeException) {
            // Premier essai raté : relancé.
        }

        $service->sendEmail($invoice->refresh());

        $this->assertSame(2, $invoice->refresh()->email_attempts);
        $this->assertNull($invoice->emailed_at);

        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context): bool => $message === 'Email de facture abandonné.'
                && ($context['invoice_id'] ?? null) === $invoice->id
                && ($context['attempts'] ?? null) === 2
                && ($context['exception'] ?? null) === RuntimeException::class
                && ! array_key_exists('error', $context),
        )->once();

        $log = ActivityLog::query()->where('action', ActivityAction::InvoiceEmailAbandoned->value)->sole();
        $this->assertSame(ActivitySubject::Invoice, $log->subject_type);
        $this->assertSame($invoice->id, $log->subject_id);
    }

    public function test_nothing_is_sent_once_the_attempts_are_used_up(): void
    {
        config(['billing.invoices.email_max_attempts' => 2]);
        $invoice = $this->invoiceWithBrokenMailer();
        Invoice::query()->whereKey($invoice->id)->update(['email_attempts' => 2]);
        Log::spy();

        app(InvoiceService::class)->sendEmail($invoice->refresh());

        $this->assertSame(2, $invoice->refresh()->email_attempts);
        Log::shouldNotHaveReceived('error');
    }

    public function test_the_catch_up_command_leaves_an_abandoned_email_alone(): void
    {
        Queue::fake();
        config(['billing.invoices.email_max_attempts' => 2]);
        $invoice = $this->invoiceWithBrokenMailer();
        Invoice::query()->whereKey($invoice->id)->update(['email_attempts' => 2]);

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        Queue::assertNotPushed(GenerateInvoice::class);
    }

    public function test_the_catch_up_command_still_retries_an_email_with_attempts_left(): void
    {
        Queue::fake();
        config(['billing.invoices.email_max_attempts' => 2]);
        $invoice = $this->invoiceWithBrokenMailer();
        Invoice::query()->whereKey($invoice->id)->update(['email_attempts' => 1]);

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        Queue::assertPushed(GenerateInvoice::class, 1);
    }

    public function test_the_attempt_counter_is_the_only_extra_column_that_can_change(): void
    {
        $invoice = $this->invoiceWithBrokenMailer();

        $invoice->forceFill(['email_attempts' => 3])->save();

        $this->assertSame(3, $invoice->fresh()?->email_attempts);
    }
}
