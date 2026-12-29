<?php

namespace Tests\Feature\Billing;

use App\Enums\PaymentStatus;
use App\Exceptions\MissingBillingAddressException;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\InvoiceService;
use App\Services\PurchaseService;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Les données de l'acheteur sont figées au moment de l'achat (tâche 23.2), pas au moment où
 * le job génère la facture, puis restent celles de la facture émise.
 */
class BuyerSnapshotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le job de facture ne doit pas tourner tout seul : la facture est émise par le test.
        Queue::fake();
    }

    private function buyer(array $attributes = []): User
    {
        $user = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.test']);
        $user->forceFill([
            'billing_street' => '3 rue des Essais',
            'billing_postal_code' => '69000',
            'billing_city' => 'Lyon',
            'billing_country' => 'FR',
            ...$attributes,
        ])->save();

        return $user;
    }

    private function paidPurchase(User $user, string $offer = 'pack-50'): Purchase
    {
        $purchases = app(PurchaseService::class);
        $purchase = $purchases->start($user, $offer);
        $purchases->complete($purchase);

        return $purchase->refresh();
    }

    private function issue(Purchase $purchase): Invoice
    {
        $invoice = app(InvoiceService::class)->issue($purchase);
        $this->assertNotNull($invoice);

        return $invoice->refresh();
    }

    public function test_the_buyer_is_frozen_when_the_purchase_is_paid(): void
    {
        $user = $this->buyer();
        $purchase = $this->paidPurchase($user);

        $user->forceFill(['name' => 'Autre Nom', 'email' => 'autre@example.test', 'billing_city' => 'Nantes'])->save();
        $data = $this->issue($purchase)->invoiceData();

        $this->assertSame('Alice Martin', $data->customerName);
        $this->assertSame('alice@example.test', $data->customerEmail);
        $this->assertNull($data->customerContactName);
        $this->assertSame(['3 rue des Essais', '69000 Lyon', 'France'], $data->customerAddress?->lines());
        $this->assertSame('FR', $data->customerAddress?->countryCode);
    }

    public function test_changing_the_account_does_not_change_an_issued_invoice(): void
    {
        $user = $this->buyer(['billing_company_name' => 'Atelier Fictif', 'billing_siren' => '000000018']);
        $invoice = $this->issue($this->paidPurchase($user));
        $before = $invoice->data;

        $user->forceFill(['name' => 'Autre Nom', 'billing_company_name' => 'Autre SARL', 'billing_street' => '1 autre voie'])->save();

        $this->assertSame($before, $invoice->fresh()->data);
    }

    public function test_the_company_name_is_the_buyer_and_the_person_is_shown_below(): void
    {
        $user = $this->buyer([
            'billing_company_name' => 'Atelier Fictif',
            'billing_siren' => '000000018',
            'billing_vat_number' => 'FR66000000018',
        ]);

        $data = $this->issue($this->paidPurchase($user))->invoiceData();

        $this->assertSame('Atelier Fictif', $data->customerName);
        $this->assertSame('Alice Martin', $data->customerContactName);
        $this->assertSame('000000018', $data->customerSiren);
        $this->assertSame('FR66000000018', $data->customerVatNumber);

        $html = view('pdf.invoice', ['invoice' => $data])->render();

        foreach (['Atelier Fictif', 'Alice Martin', '3 rue des Essais', '69000 Lyon', "SIREN\u{00A0}: 000000018", "TVA\u{00A0}: FR66000000018"] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertLessThan(strpos($html, 'Alice Martin'), strpos($html, 'Atelier Fictif'));
    }

    public function test_the_seller_address_note_and_payment_code_are_frozen_too(): void
    {
        $invoice = $this->issue($this->paidPurchase($this->buyer()));

        config([
            'billing.seller.city' => 'Ailleurs',
            'billing.invoices.demo_notice' => 'Autre mention',
            'billing.invoices.payment_means_code' => '10',
        ]);
        $data = $invoice->fresh()->invoiceData();

        $this->assertSame('Mémo_PME Démonstration (société fictive)', $data->sellerName);
        $this->assertSame('Paris', $data->sellerAddress?->city);
        $this->assertSame('FR', $data->sellerAddress?->countryCode);
        $this->assertSame('68', $data->paymentMeansCode);
        $this->assertSame('Document de démonstration, paiement simulé, sans valeur comptable', $data->note);
        $this->assertStringNotContainsString('Autre mention', view('pdf.invoice', ['invoice' => $data])->render());
    }

    public function test_a_payment_without_a_billing_address_is_refused_and_stays_pending(): void
    {
        $user = User::factory()->withoutBillingAddress()->create();
        $purchases = app(PurchaseService::class);
        $purchase = $purchases->start($user, 'pack-50');
        $balance = $user->fresh()->credits_balance;

        try {
            $purchases->complete($purchase);
            $this->fail('Un paiement sans adresse de facturation devrait être refusé.');
        } catch (MissingBillingAddressException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }

        $this->assertSame(PaymentStatus::Pending, $purchase->fresh()->status);
        $this->assertNull($purchase->fresh()->billing_snapshot);
        $this->assertSame($balance, $user->fresh()->credits_balance);
    }

    public function test_an_incomplete_address_counts_as_missing(): void
    {
        $this->assertTrue($this->buyer()->hasBillingAddress());
        $this->assertFalse(User::factory()->withoutBillingAddress()->create()->hasBillingAddress());

        foreach (['billing_street', 'billing_postal_code', 'billing_city', 'billing_country'] as $column) {
            $user = User::factory()->create();
            $user->forceFill([$column => null])->save();

            $this->assertFalse($user->hasBillingAddress(), $column);
        }
    }

    public function test_a_renewal_freezes_the_address_of_that_day(): void
    {
        $user = $this->buyer();
        $this->paidPurchase($user, 'monthly');
        $user->forceFill(['billing_city' => 'Nantes'])->save();

        $this->travel(32)->days();
        app(SubscriptionService::class)->renewDue();

        $renewal = Purchase::query()->latest('id')->firstOrFail();
        $this->assertSame('Nantes', $renewal->billing_snapshot['address']['city']);
    }

    public function test_a_renewal_without_address_is_kept_and_gives_a_plain_invoice(): void
    {
        $user = $this->buyer();
        $this->paidPurchase($user, 'monthly');
        $user->forceFill(['billing_street' => null])->save();

        $this->travel(32)->days();

        $this->assertSame(1, app(SubscriptionService::class)->renewDue());
        $data = $this->issue(Purchase::query()->latest('id')->firstOrFail())->invoiceData();
        $this->assertNull($data->customerAddress);
        $this->assertSame('Alice Martin', $data->customerName);
    }

    public function test_an_old_purchase_without_snapshot_never_reads_the_current_address(): void
    {
        $purchase = Purchase::factory()->for($this->buyer(['billing_company_name' => 'Atelier Fictif']))->create();

        $data = $this->issue($purchase)->invoiceData();

        $this->assertSame('Alice Martin', $data->customerName);
        $this->assertNull($data->customerAddress);
        $this->assertNull($data->customerContactName);
    }

    public function test_control_characters_are_removed_from_the_frozen_name_and_address(): void
    {
        $user = $this->buyer([
            'billing_street' => "3 rue\u{0007} des\nEssais\u{0000}",
            'billing_city' => "  Ly\u{001B}on ",
            'billing_company_name' => "Atelier\u{200B}\t\tFictif",
        ]);
        $user->forceFill(['name' => "Alice\u{0007}\r\n  Martin\u{0008}"])->save();

        $data = $this->issue($this->paidPurchase($user))->invoiceData();

        $this->assertSame('Atelier Fictif', $data->customerName);
        $this->assertSame('Alice Martin', $data->customerContactName);
        $this->assertSame(['3 rue des Essais', '69000 Lyon', 'France'], $data->customerAddress?->lines());
    }

    public function test_the_name_of_an_old_purchase_without_snapshot_is_cleaned_too(): void
    {
        $user = $this->buyer();
        $user->forceFill(['name' => "Alice\u{0007} Martin"])->save();

        $data = $this->issue(Purchase::factory()->for($user)->create())->invoiceData();

        $this->assertSame('Alice Martin', $data->customerName);
    }

    public function test_deleting_the_account_erases_the_snapshots_but_keeps_the_invoices(): void
    {
        $user = $this->buyer();
        $purchase = $this->paidPurchase($user);
        $invoice = $this->issue($purchase);
        $before = $invoice->data;

        app(AccountDeletionService::class)->delete($user);

        $this->assertNull($purchase->fresh()->billing_snapshot);
        $this->assertSame($before, $invoice->fresh()->data);
    }
}
