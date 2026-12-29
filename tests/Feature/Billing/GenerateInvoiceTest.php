<?php

namespace Tests\Feature\Billing;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Events\PurchaseCompleted;
use App\Jobs\GenerateInvoice;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\InvoiceService;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;
use Throwable;

class GenerateInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function pendingPurchase(string $offer = 'pack-200'): Purchase
    {
        $user = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.test']);

        return app(PurchaseService::class)->start($user, $offer);
    }

    /**
     * @return list<Email>
     */
    private function sentEmails(): array
    {
        $transport = app('mail.manager')->mailer('array')->getSymfonyTransport();

        return $transport->messages()
            ->map(fn ($sent): Email => $sent->getOriginalMessage())
            ->values()
            ->all();
    }

    public function test_a_successful_payment_creates_the_invoice_the_pdf_and_the_email(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $purchase = $this->pendingPurchase();

        app(PurchaseService::class)->complete($purchase);

        $invoice = Invoice::query()->where('purchase_id', $purchase->id)->first();
        $this->assertNotNull($invoice);
        $this->assertSame('MEMO-2026-000001', $invoice->number);
        $this->assertNotNull($invoice->pdf_path);
        $this->assertTrue(app(InvoiceService::class)->disk()->exists($invoice->pdf_path));
        $this->assertNotNull($invoice->emailed_at);
    }

    public function test_the_email_has_a_short_french_text_and_the_pdf_attached(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $purchase = $this->pendingPurchase();

        app(PurchaseService::class)->complete($purchase);

        $emails = $this->sentEmails();
        $this->assertCount(1, $emails);
        $email = $emails[0];

        $this->assertSame('alice@example.test', $email->getTo()[0]->getAddress());
        $this->assertStringContainsString('MEMO-2026-000001', (string) $email->getSubject());
        $this->assertStringContainsString('pièce jointe', (string) $email->getTextBody());
        $this->assertStringContainsString('Pack de 200 requêtes', (string) $email->getTextBody());

        $attachments = $email->getAttachments();
        $this->assertCount(1, $attachments);
        $this->assertSame('Facture-MEMO-2026-000001.pdf', $attachments[0]->getFilename());
        $this->assertSame('application/pdf', $attachments[0]->getMediaType().'/'.$attachments[0]->getMediaSubtype());
        $this->assertStringStartsWith('%PDF', $attachments[0]->getBody());
    }

    public function test_a_failed_payment_creates_no_invoice_and_sends_no_email(): void
    {
        $purchase = $this->pendingPurchase();

        app(PurchaseService::class)->fail($purchase);

        $this->assertDatabaseCount('invoices', 0);
        $this->assertCount(0, $this->sentEmails());
        $this->assertSame([], Storage::disk((string) config('billing.invoices.disk'))->allFiles());
    }

    public function test_a_second_event_for_the_same_purchase_changes_nothing(): void
    {
        $purchase = $this->pendingPurchase();
        app(PurchaseService::class)->complete($purchase);

        event(new PurchaseCompleted($purchase->fresh() ?? $purchase));
        event(new PurchaseCompleted($purchase->fresh() ?? $purchase));

        $this->assertDatabaseCount('invoices', 1);
        $this->assertCount(1, $this->sentEmails());
        $this->assertCount(2, Storage::disk((string) config('billing.invoices.disk'))->allFiles(), 'Un PDF et son XML.');
    }

    public function test_a_subscription_renewal_gets_its_own_invoice(): void
    {
        $user = User::factory()->create();
        $first = Purchase::factory()->for($user)->create(['type' => PurchaseType::Subscription, 'label' => 'Abonnement mensuel', 'amount_cents' => 990]);
        $renewal = Purchase::factory()->for($user)->create(['type' => PurchaseType::Subscription, 'label' => 'Abonnement mensuel', 'amount_cents' => 990]);

        event(new PurchaseCompleted($first));
        event(new PurchaseCompleted($renewal));

        $numbers = Invoice::query()->orderBy('id')->pluck('number')->all();
        $this->assertCount(2, $numbers);
        $this->assertCount(2, array_unique($numbers));
        $this->assertCount(2, $this->sentEmails());
    }

    public function test_the_email_is_not_sent_again_when_it_already_left(): void
    {
        $purchase = $this->pendingPurchase();
        app(PurchaseService::class)->complete($purchase);
        $invoice = Invoice::query()->firstOrFail();
        $this->assertCount(1, $this->sentEmails());

        app(InvoiceService::class)->sendEmail($invoice->fresh() ?? $invoice);

        $this->assertCount(1, $this->sentEmails());
    }

    public function test_a_pdf_failure_is_logged_and_does_not_undo_the_payment(): void
    {
        Log::spy();
        $this->app->bind('dompdf.wrapper', fn () => throw new RuntimeException('Échec simulé du PDF'));
        $purchase = $this->pendingPurchase();

        $paid = app(PurchaseService::class)->complete($purchase);

        $this->assertTrue($paid);
        $this->assertSame(PaymentStatus::Paid, $purchase->fresh()?->status);

        $invoice = Invoice::query()->first();
        $this->assertNotNull($invoice, 'La facture est émise avant le PDF : elle garde son numéro.');
        $this->assertNull($invoice->pdf_path);
        $this->assertNull($invoice->emailed_at);
        $this->assertCount(0, $this->sentEmails());

        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context): bool => ($context['invoice_id'] ?? null) === $invoice->id
                && ($context['exception'] ?? null) === RuntimeException::class,
        )->atLeast()->once();
    }

    /**
     * Toutes les lignes écrites dans le journal pendant `$action`, contexte compris.
     */
    private function logsOf(callable $action): string
    {
        $lines = [];
        Log::listen(function (MessageLogged $message) use (&$lines): void {
            $context = $message->context;

            if (($context['exception'] ?? null) instanceof Throwable) {
                $context['exception'] = (string) $context['exception'];
            }

            $lines[] = $message->message.' '.json_encode($context, JSON_UNESCAPED_UNICODE);
        });

        $action();

        return implode("\n", $lines);
    }

    public function test_a_failure_logs_the_invoice_id_the_error_class_and_a_code_but_never_the_message(): void
    {
        $purchase = $this->pendingPurchase();
        $this->app->bind('dompdf.wrapper', fn () => throw new RuntimeException('Refus pour alice@example.test, 12 rue des Lilas', 42));
        $thrown = null;

        $logs = $this->logsOf(function () use ($purchase, &$thrown): void {
            $purchase->forceFill(['status' => PaymentStatus::Paid, 'paid_at' => now()])->save();

            try {
                dispatch_sync(new GenerateInvoice($purchase));
            } catch (Throwable $exception) {
                $thrown = $exception;
                report($exception);
            }
        });

        $invoiceId = Invoice::query()->where('purchase_id', $purchase->id)->value('id');
        $this->assertNotNull($thrown);
        $this->assertStringNotContainsString('alice@example.test', $logs.$thrown);
        $this->assertStringNotContainsString('Lilas', $logs.$thrown);
        $this->assertStringContainsString('Facture non générée.', $logs);
        $this->assertStringContainsString('"invoice_id":'.$invoiceId.',', $logs);
        $this->assertStringContainsString('"code":"42"', $logs);
        $this->assertStringContainsString(json_encode(RuntimeException::class), $logs);
    }

    public function test_an_abandoned_email_logs_no_raw_message(): void
    {
        config(['billing.invoices.email_max_attempts' => 1]);
        $purchase = $this->pendingPurchase();
        Mail::shouldReceive('mailer')->andThrow(new RuntimeException('550 alice@example.test refusée'));

        $logs = $this->logsOf(fn () => app(PurchaseService::class)->complete($purchase));

        $this->assertStringContainsString('Email de facture abandonné.', $logs);
        $this->assertStringNotContainsString('550', $logs);
    }
}
