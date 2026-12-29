<?php

namespace Tests\Feature\Billing;

use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\EInvoice\CiiInvoiceWriter;
use App\Services\EInvoice\InvoicePdfRenderer;
use App\Services\InvoiceService;
use App\Services\PurchaseService;
use App\Services\SubscriptionService;
use App\Support\InvoiceData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\EInvoice\ReadsFacturX;
use Tests\TestCase;

/**
 * Facture électronique après chaque achat (tâche 23.4) : PDF Factur-X et XML si la facture le permet,
 * PDF simple sinon. Un refus ou une panne ne touche jamais l'achat ni l'email.
 */
class FacturXGenerationTest extends TestCase
{
    use ReadsFacturX;
    use RefreshDatabase;

    /** @var list<MessageLogged> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-29 10:00:00');
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged[] = $event;
        });
    }

    private function buy(string $offer = 'pack-50', ?User $user = null): Purchase
    {
        $user ??= User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.test', 'billing_street' => '3 rue des Essais']);
        $purchase = app(PurchaseService::class)->start($user, $offer);
        $this->assertTrue(app(PurchaseService::class)->complete($purchase));

        return $purchase->refresh();
    }

    /** Facture émise, dont le job n'a pas encore tourné. */
    private function issuedWithoutFiles(): Invoice
    {
        Queue::fake();
        $invoice = app(InvoiceService::class)->issue($this->buy());
        $this->assertNotNull($invoice);

        return $invoice;
    }

    private function invoiceOf(Purchase $purchase): Invoice
    {
        return Invoice::query()->where('purchase_id', $purchase->id)->sole();
    }

    private function file(?string $path): string
    {
        $this->assertNotNull($path);

        return (string) app(InvoiceService::class)->disk()->get($path);
    }

    private function sentEmailCount(): int
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count();
    }

    private function breakTheWriter(): void
    {
        $this->app->instance(CiiInvoiceWriter::class, new class extends CiiInvoiceWriter
        {
            public function write(InvoiceData $invoice): string
            {
                throw new RuntimeException('Panne sur la facture de '.$invoice->customerName);
            }
        });
    }

    private function breakTheFacturXPdf(): void
    {
        $this->app->instance(InvoicePdfRenderer::class, new class extends InvoicePdfRenderer
        {
            public function facturX(InvoiceData $invoice, string $xml): string
            {
                throw new RuntimeException('Panne du PDF/A pour '.$invoice->customerName);
            }
        });
    }

    private function repairTheWriter(): void
    {
        $this->app->forgetInstance(CiiInvoiceWriter::class);
    }

    /**
     * @return list<MessageLogged>
     */
    private function logsOf(string $message): array
    {
        return array_values(array_filter($this->logged, fn (MessageLogged $event): bool => $event->message === $message));
    }

    private function assertNothingPersonalWasLogged(): void
    {
        $text = (string) json_encode(array_map(fn (MessageLogged $event): array => [$event->message, $event->context], $this->logged), JSON_UNESCAPED_UNICODE);

        foreach (['Alice', 'alice@example.test', 'rue des Essais'] as $personal) {
            $this->assertStringNotContainsString($personal, $text);
        }
    }

    private function assertPaidWithASimplePdfSentByEmail(Purchase $purchase): Invoice
    {
        $invoice = $this->invoiceOf($purchase);
        $this->assertSame(PaymentStatus::Paid, $purchase->status);
        $this->assertSimplePdf($this->file($invoice->pdf_path));
        $this->assertNotNull($invoice->emailed_at);
        $this->assertSame(1, $this->sentEmailCount());

        return $invoice;
    }

    public function test_a_purchase_gives_a_factur_x_pdf_and_its_xml(): void
    {
        $invoice = $this->invoiceOf($this->buy());

        $xml = $this->file($invoice->xml_path);
        $this->assertMatchesRegularExpression('#^2026/[0-9a-f-]{36}\.xml$#', (string) $invoice->xml_path);
        $this->assertSame(app(CiiInvoiceWriter::class)->write($invoice->invoiceData()), $xml);
        $this->assertFacturX($this->file($invoice->pdf_path), $xml);
        $this->assertNull($invoice->xml_failed_at);
        $this->assertSame(0, $invoice->xml_attempts);
        $this->assertSame([], $this->logged);
    }

    public function test_a_renewal_gives_a_factur_x_pdf_with_its_own_period(): void
    {
        $this->buy('monthly');
        $this->travelTo('2027-01-29 10:20:00');
        app(SubscriptionService::class)->renewDue();

        $invoice = $this->invoiceOf(Purchase::query()->latest('id')->firstOrFail());
        $xml = $this->file($invoice->xml_path);

        $this->assertFacturX($this->file($invoice->pdf_path), $xml);
        $this->assertMatchesRegularExpression('#20270129</udt:DateTimeString>\s*</ram:StartDateTime>\s*<ram:EndDateTime>\s*<udt:DateTimeString format="102">20270227<#', $xml);
    }

    public function test_a_renewal_without_a_billing_address_gives_a_simple_pdf_and_is_never_retried(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();
        $subscriber = Purchase::factory()->for($user)->create();
        Subscription::factory()->for($user)->create(['purchase_id' => $subscriber->id, 'current_period_ends_at' => now()->subMinute()]);
        app(SubscriptionService::class)->renewDue();

        $invoice = $this->assertPaidWithASimplePdfSentByEmail(Purchase::query()->latest('id')->firstOrFail());
        $this->assertNull($invoice->xml_path);
        $this->assertNull($invoice->xml_failed_at);

        $warnings = $this->logsOf('Facture électronique non produite : données manquantes.');
        $this->assertCount(1, $warnings);
        $this->assertSame('warning', $warnings[0]->level);
        $this->assertStringContainsString('BT-55', $warnings[0]->context['reason']);

        $this->travel(1)->hours();
        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();
        $ofThisInvoice = array_filter(
            $this->logsOf('Facture électronique non produite : données manquantes.'),
            fn (MessageLogged $event): bool => $event->context['invoice_id'] === $invoice->id,
        );
        $this->assertCount(1, $ofThisInvoice);
    }

    public function test_an_amount_the_writer_refuses_never_blocks_the_purchase(): void
    {
        config(['billing.packs.pack-50.price_cents' => 999]);

        $invoice = $this->assertPaidWithASimplePdfSentByEmail($this->buy());

        $this->assertNull($invoice->xml_path);
        $this->assertNotNull($invoice->xml_failed_at);
        $this->assertSame(1, $invoice->xml_attempts);
        $errors = $this->logsOf('Facture électronique non produite.');
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('BR-CO-17', $errors[0]->context['reason']);
        $this->assertNothingPersonalWasLogged();
    }

    public function test_an_unexpected_error_never_blocks_the_purchase_and_its_message_is_not_logged(): void
    {
        $this->breakTheWriter();

        $invoice = $this->assertPaidWithASimplePdfSentByEmail($this->buy());

        $this->assertNotNull($invoice->xml_failed_at);
        $errors = $this->logsOf('Facture électronique non produite.');
        $this->assertCount(1, $errors);
        $this->assertSame(RuntimeException::class, $errors[0]->context['exception']);
        $this->assertSame($invoice->id, $errors[0]->context['invoice_id']);
        $this->assertNothingPersonalWasLogged();
    }

    public function test_a_failure_of_the_factur_x_pdf_alone_keeps_the_xml_and_sends_a_simple_pdf(): void
    {
        $this->breakTheFacturXPdf();

        $invoice = $this->assertPaidWithASimplePdfSentByEmail($this->buy());

        $this->assertStringContainsString('CrossIndustryInvoice', $this->file($invoice->xml_path));
        $this->assertNotNull($invoice->xml_failed_at);

        // Rien à rejouer : le XML existe, et un PDF déjà envoyé ne change pas.
        $this->travel(1)->hours();
        $this->artisan('billing:generate-missing-invoices')->expectsOutputToContain('Aucune facture à générer')->assertSuccessful();
    }

    public function test_the_xml_is_replayed_later_without_touching_the_pdf_nor_sending_the_email_again(): void
    {
        $this->breakTheWriter();
        $purchase = $this->buy();
        $before = $this->invoiceOf($purchase);
        $pdf = $this->file($before->pdf_path);
        $this->repairTheWriter();
        $this->travel(1)->hours();

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        $after = $this->invoiceOf($purchase);
        $this->assertStringContainsString($after->number, $this->file($after->xml_path));
        $this->assertSame($before->pdf_path, $after->pdf_path);
        $this->assertSame($pdf, $this->file($after->pdf_path));
        $this->assertSame(1, $this->sentEmailCount());

        $this->artisan('billing:generate-missing-invoices')->expectsOutputToContain('Aucune facture à générer')->assertSuccessful();
    }

    public function test_the_replay_stops_after_the_maximum_number_of_attempts(): void
    {
        config(['billing.invoices.xml_max_attempts' => 2]);
        $this->breakTheWriter();
        $purchase = $this->buy();
        $this->travel(1)->hours();

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();
        $this->artisan('billing:generate-missing-invoices')->expectsOutputToContain('Aucune facture à générer')->assertSuccessful();

        $this->assertSame(2, $this->invoiceOf($purchase)->xml_attempts);
        $this->assertCount(2, $this->logsOf('Facture électronique non produite.'));
        $this->assertCount(1, $this->logsOf('Facture électronique abandonnée.'));
        $this->assertNothingPersonalWasLogged();
    }

    public function test_an_invoice_issued_before_this_feature_never_gets_an_xml_even_with_complete_data(): void
    {
        $purchase = $this->buy();
        $invoice = $this->invoiceOf($purchase);
        app(InvoiceService::class)->disk()->delete((string) $invoice->xml_path);
        // Comme en production avant la 23.4 : PDF simple, email parti, aucun XML et aucun échec noté.
        $invoice->forceFill(['xml_path' => null])->save();
        $this->travel(1)->hours();

        $this->artisan('billing:generate-missing-invoices')->expectsOutputToContain('Aucune facture à générer')->assertSuccessful();
        app(InvoiceService::class)->retryXml($invoice);
        app(InvoiceService::class)->disk()->delete((string) $invoice->pdf_path);
        app(InvoiceService::class)->renderPdf($invoice);

        $this->assertNull($invoice->refresh()->xml_path);
        $this->assertSimplePdf($this->file($invoice->pdf_path));
    }

    public function test_a_lost_factur_x_pdf_is_rebuilt_with_the_same_xml(): void
    {
        $invoice = $this->invoiceOf($this->buy());
        $xml = $this->file($invoice->xml_path);
        app(InvoiceService::class)->disk()->delete((string) $invoice->pdf_path);

        app(InvoiceService::class)->renderPdf($invoice);

        $this->assertFacturX($this->file($invoice->refresh()->pdf_path), $xml);
    }

    public function test_a_lost_pdf_is_rebuilt_even_when_its_xml_file_is_lost_too(): void
    {
        $invoice = $this->invoiceOf($this->buy());
        $xml = $this->file($invoice->xml_path);
        app(InvoiceService::class)->disk()->delete([(string) $invoice->pdf_path, (string) $invoice->xml_path]);

        app(InvoiceService::class)->renderPdf($invoice);

        $this->assertSame($xml, $this->file($invoice->refresh()->xml_path));
        $this->assertFacturX($this->file($invoice->pdf_path), $xml);
    }

    public function test_a_lost_pdf_is_rebuilt_as_a_simple_pdf_when_the_factur_x_pdf_fails(): void
    {
        $invoice = $this->invoiceOf($this->buy());
        app(InvoiceService::class)->disk()->delete((string) $invoice->pdf_path);
        $this->breakTheFacturXPdf();

        app(InvoiceService::class)->renderPdf($invoice);

        $this->assertSimplePdf($this->file($invoice->refresh()->pdf_path));
        $this->assertCount(1, $this->logsOf('Facture électronique non produite.'));
        $this->assertNothingPersonalWasLogged();
    }

    public function test_a_failed_attempt_leaves_no_file_behind(): void
    {
        $this->app->instance(InvoicePdfRenderer::class, new class extends InvoicePdfRenderer
        {
            public function plain(InvoiceData $invoice): string
            {
                throw new RuntimeException('Panne du PDF');
            }

            public function facturX(InvoiceData $invoice, string $xml): string
            {
                throw new RuntimeException('Panne du PDF/A');
            }
        });
        $invoice = $this->issuedWithoutFiles();

        try {
            app(InvoiceService::class)->renderPdf($invoice);
            $this->fail('La panne du PDF doit remonter : le job recommence.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Panne du PDF', $exception->getMessage());
        }

        $this->assertSame([], app(InvoiceService::class)->disk()->allFiles());
    }

    public function test_files_are_removed_when_the_invoice_cannot_be_saved(): void
    {
        $invoice = $this->issuedWithoutFiles();
        Invoice::saving(fn () => throw new RuntimeException('Base injoignable'));

        try {
            app(InvoiceService::class)->renderPdf($invoice);
            $this->fail('La panne de la base doit remonter : le job recommence.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Base injoignable', $exception->getMessage());
        }

        $this->assertSame([], app(InvoiceService::class)->disk()->allFiles());
    }

    #[DataProvider('namesTheFontCannotDraw')]
    public function test_a_name_the_font_cannot_draw_still_gives_a_factur_x_pdf(string $name): void
    {
        $user = User::factory()->create(['name' => $name, 'billing_street' => $name.' 12']);

        $invoice = $this->invoiceOf($this->buy(user: $user));

        $xml = $this->file($invoice->xml_path);
        $this->assertStringContainsString($name, $xml);
        $this->assertFacturX($this->file($invoice->pdf_path), $xml);
        $this->assertSame([], $this->logged);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function namesTheFontCannotDraw(): array
    {
        return ['symbole' => ['⭐ Boutique'], 'chinois' => ['王小明'], 'thaï' => ['สมชาย'], 'hindi' => ['राम कुमार']];
    }

    public function test_a_lost_simple_pdf_is_rebuilt_as_a_simple_pdf_even_when_the_xml_came_later(): void
    {
        $this->breakTheWriter();
        $invoice = $this->invoiceOf($this->buy());
        $this->repairTheWriter();
        app(InvoiceService::class)->retryXml($invoice);
        app(InvoiceService::class)->disk()->delete((string) $invoice->pdf_path);

        app(InvoiceService::class)->renderPdf($invoice->refresh());

        $this->assertNotNull($invoice->refresh()->xml_path);
        $this->assertSimplePdf($this->file($invoice->pdf_path));
    }
}
