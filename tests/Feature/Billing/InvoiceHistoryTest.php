<?php

namespace Tests\Feature\Billing;

use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function readyInvoice(User $user): Invoice
    {
        $purchase = Purchase::factory()->for($user)->create(['label' => 'Pack de 200 requêtes']);
        $invoice = app(InvoiceService::class)->issue($purchase);
        $this->assertNotNull($invoice);
        app(InvoiceService::class)->renderPdf($invoice);

        return $invoice->refresh();
    }

    /**
     * Le contenu de la page, sans la barre latérale.
     */
    private function mainOf(string $html): string
    {
        preg_match('#<main id="contenu".*?</main>#s', $html, $matches);

        return $matches[0] ?? $html;
    }

    public function test_a_paid_purchase_shows_its_invoice_number_and_a_download_button(): void
    {
        $user = User::factory()->create();
        $invoice = $this->readyInvoice($user);

        $page = $this->actingAs($user)->get(route('credits.index'));

        $page->assertOk()
            ->assertSee($invoice->number)
            ->assertSee('Télécharger la facture')
            ->assertSee(route('credits.invoice', $invoice->purchase_id), false);
        $this->assertStringNotContainsString('wire:poll', $this->mainOf((string) $page->getContent()));
    }

    public function test_a_paid_purchase_without_pdf_shows_a_preparing_message_and_refreshes_itself(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->for($user)->create();

        $page = $this->actingAs($user)->get(route('credits.index'));

        $page->assertOk()
            ->assertSee('Facture en cours de préparation')
            ->assertDontSee('Télécharger la facture');
        $this->assertStringContainsString('wire:poll', $this->mainOf((string) $page->getContent()));
    }

    public function test_an_invoice_without_pdf_shows_the_preparing_message_too(): void
    {
        $user = User::factory()->create();
        $purchase = Purchase::factory()->for($user)->create();
        app(InvoiceService::class)->issue($purchase);

        $this->actingAs($user)->get(route('credits.index'))
            ->assertSee('Facture en cours de préparation')
            ->assertDontSee('Télécharger la facture');
    }

    public function test_a_pending_or_failed_purchase_shows_no_invoice_block(): void
    {
        $user = User::factory()->create();
        Purchase::factory()->for($user)->create(['status' => PaymentStatus::Pending, 'paid_at' => null]);
        Purchase::factory()->for($user)->create(['status' => PaymentStatus::Failed, 'paid_at' => null]);

        $page = $this->actingAs($user)->get(route('credits.index'));

        $page->assertOk()->assertDontSee('Facture')->assertDontSee('Télécharger');
        $this->assertStringNotContainsString('wire:poll', $this->mainOf((string) $page->getContent()));
    }

    public function test_the_history_never_shows_the_invoice_of_another_account(): void
    {
        $other = $this->readyInvoice(User::factory()->create());

        $this->actingAs(User::factory()->create())
            ->get(route('credits.index'))
            ->assertOk()
            ->assertDontSee($other->number);
    }

    public function test_the_admin_list_links_to_the_admin_download_route(): void
    {
        $invoice = $this->readyInvoice(User::factory()->create());

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.purchases.index'))
            ->assertOk()
            ->assertSee($invoice->number)
            ->assertSee(route('admin.purchases.invoice', $invoice->purchase_id), false)
            ->assertDontSee(route('credits.invoice', $invoice->purchase_id), false);
    }

    public function test_each_download_link_names_its_invoice_for_screen_readers(): void
    {
        $user = User::factory()->create();
        $invoice = $this->readyInvoice($user);

        $this->actingAs($user)->get(route('credits.index'))
            ->assertSee('Télécharger la facture<span class="sr-only"> '.$invoice->number.'</span>', false);
    }
}
