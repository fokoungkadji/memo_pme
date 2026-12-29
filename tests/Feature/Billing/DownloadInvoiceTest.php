<?php

namespace Tests\Feature\Billing;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\InvoiceService;
use App\Support\BuyerSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DownloadInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function invoiceFor(User $user, bool $withPdf = true): Invoice
    {
        $this->travelTo('2026-12-23 10:00:00');
        $purchase = Purchase::factory()->for($user)->create([
            'label' => 'Pack de 200 requêtes',
            'amount_cents' => 1490,
            'billing_snapshot' => BuyerSnapshot::fromUser($user)->toArray(),
        ]);
        $invoice = app(InvoiceService::class)->issue($purchase);
        $this->assertNotNull($invoice);

        if ($withPdf) {
            app(InvoiceService::class)->renderPdf($invoice);
        }

        return $invoice->refresh();
    }

    public function test_the_owner_downloads_the_pdf_of_the_invoice(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);

        $response = $this->actingAs($user)->get(route('credits.invoice', $invoice->purchase_id));

        $response->assertOk()->assertDownload('Facture-MEMO-2026-000001.pdf');
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->streamedContent());
    }

    public function test_another_user_gets_a_not_found_page(): void
    {
        $invoice = $this->invoiceFor(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->get(route('credits.invoice', $invoice->purchase_id))
            ->assertNotFound();
    }

    public function test_an_admin_also_gets_a_not_found_page_on_the_customer_route(): void
    {
        $invoice = $this->invoiceFor(User::factory()->create());

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('credits.invoice', $invoice->purchase_id))
            ->assertNotFound();
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $invoice = $this->invoiceFor(User::factory()->create());

        $this->get(route('credits.invoice', $invoice->purchase_id))->assertRedirect(route('login'));
    }

    public function test_an_unverified_account_is_refused(): void
    {
        $user = User::factory()->unverified()->create();
        $invoice = $this->invoiceFor($user);

        $this->actingAs($user)
            ->get(route('credits.invoice', $invoice->purchase_id))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_a_deactivated_account_cannot_download(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);
        $user->forceFill(['is_active' => false])->save();

        $this->actingAs($user)
            ->get(route('credits.invoice', $invoice->purchase_id))
            ->assertRedirect();
    }

    public function test_a_purchase_without_a_ready_invoice_gives_a_not_found_page(): void
    {
        $user = User::factory()->create();
        $withoutPdf = $this->invoiceFor($user, withPdf: false);
        $withoutInvoice = Purchase::factory()->for($user)->create();

        $this->actingAs($user)->get(route('credits.invoice', $withoutPdf->purchase_id))->assertNotFound();
        $this->actingAs($user)->get(route('credits.invoice', $withoutInvoice))->assertNotFound();
    }

    public function test_a_missing_file_gives_a_not_found_page(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);
        app(InvoiceService::class)->disk()->delete((string) $invoice->pdf_path);

        $this->actingAs($user)->get(route('credits.invoice', $invoice->purchase_id))->assertNotFound();
    }

    public function test_an_identifier_too_long_for_an_integer_is_a_not_found_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/credits/factures/99999999999999999999')
            ->assertNotFound();
    }

    public function test_an_admin_downloads_any_invoice_and_the_download_is_logged(): void
    {
        $invoice = $this->invoiceFor(User::factory()->create());
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.purchases.invoice', $invoice->purchase_id));

        $response->assertOk()->assertDownload('Facture-MEMO-2026-000001.pdf');
        $log = ActivityLog::query()->where('action', ActivityAction::AdminInvoiceDownloaded)->sole();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(ActivitySubject::Invoice, $log->subject_type);
        $this->assertSame($invoice->id, $log->subject_id);
    }

    public function test_a_regular_user_cannot_use_the_admin_route(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);

        $this->actingAs($user)
            ->get(route('admin.purchases.invoice', $invoice->purchase_id))
            ->assertForbidden();
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminInvoiceDownloaded)->count());
    }

    public function test_an_admin_downloading_an_invoice_that_is_not_ready_gets_a_not_found_page_without_a_log(): void
    {
        $invoice = $this->invoiceFor(User::factory()->create(), withPdf: false);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.purchases.invoice', $invoice->purchase_id))
            ->assertNotFound();
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminInvoiceDownloaded)->count());
    }

    public function test_an_admin_can_still_download_the_invoice_of_a_deleted_account(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);
        $invoice->purchase?->forceFill(['user_id' => null])->save();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.purchases.invoice', $invoice->purchase_id))
            ->assertOk();
    }

    public function test_the_owner_downloads_the_xml_of_the_invoice(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);

        $response = $this->actingAs($user)->get(route('credits.invoice.xml', $invoice->purchase_id));

        $response->assertOk()->assertDownload('Facture-MEMO-2026-000001.xml');
        $response->assertHeader('Content-Type', 'application/xml');
        $this->assertStringContainsString('MEMO-2026-000001', $response->streamedContent());
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminInvoiceDownloaded)->count());
    }

    public function test_the_xml_of_another_account_is_a_not_found_page_even_for_an_admin(): void
    {
        $invoice = $this->invoiceFor(User::factory()->create());

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $other) {
            $this->actingAs($other)->get(route('credits.invoice.xml', $invoice->purchase_id))->assertNotFound();
        }
    }

    public function test_a_guest_cannot_download_the_xml(): void
    {
        $invoice = $this->invoiceFor(User::factory()->create());

        $this->get(route('credits.invoice.xml', $invoice->purchase_id))->assertRedirect(route('login'));
        $this->get(route('admin.purchases.invoice.xml', $invoice->purchase_id))->assertRedirect(route('login'));
    }

    public function test_an_older_invoice_without_xml_gives_a_not_found_page_and_keeps_its_pdf(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);
        $invoice->forceFill(['xml_path' => null])->save();

        $this->actingAs($user)->get(route('credits.invoice.xml', $invoice->purchase_id))->assertNotFound();
        $this->actingAs($user)->get(route('credits.invoice', $invoice->purchase_id))->assertOk();
        $this->actingAs($user)->get(route('credits.index'))->assertDontSee(route('credits.invoice.xml', $invoice->purchase_id));

        $this->actingAs(User::factory()->admin()->create())->get(route('admin.purchases.invoice.xml', $invoice->purchase_id))->assertNotFound();
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminInvoiceDownloaded)->count());
    }

    public function test_the_purchase_pages_offer_the_pdf_and_the_xml(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);

        $this->actingAs($user)->get(route('credits.index'))
            ->assertSee(route('credits.invoice', $invoice->purchase_id))
            ->assertSee(route('credits.invoice.xml', $invoice->purchase_id));
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.purchases.index'))
            ->assertSee(route('admin.purchases.invoice.xml', $invoice->purchase_id));
    }

    public function test_an_admin_downloads_the_xml_and_the_download_is_logged_without_personal_data(): void
    {
        $invoice = $this->invoiceFor(User::factory()->create(['name' => 'Alice Martin']));
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.purchases.invoice.xml', $invoice->purchase_id))
            ->assertOk()->assertDownload('Facture-MEMO-2026-000001.xml')->assertHeader('Content-Type', 'application/xml');

        $log = ActivityLog::query()->where('action', ActivityAction::AdminInvoiceDownloaded)->sole();
        $this->assertSame([$admin->id, $invoice->id, null], [$log->user_id, $log->subject_id, $log->subject_label]);
    }

    public function test_a_regular_user_cannot_use_the_admin_xml_route(): void
    {
        $user = User::factory()->create();
        $invoice = $this->invoiceFor($user);

        $this->actingAs($user)->get(route('admin.purchases.invoice.xml', $invoice->purchase_id))->assertForbidden();
    }
}
