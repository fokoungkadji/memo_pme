<?php

namespace Tests\Feature;

use App\Contracts\PaymentGateway;
use App\Enums\PurchaseType;
use App\Services\OfferCatalog;
use App\Services\Payment\SimulatedGateway;
use App\Support\InvoiceAmounts;
use InvalidArgumentException;
use Tests\TestCase;

class BillingConfigTest extends TestCase
{
    public function test_every_offer_has_a_positive_integer_price_and_quota(): void
    {
        foreach (app(OfferCatalog::class)->all() as $offer) {
            $this->assertGreaterThan(0, $offer->priceCents, $offer->id);
            $this->assertGreaterThan(0, $offer->requests, $offer->id);
            $this->assertNotSame('', $offer->label);
        }

        $this->assertGreaterThan(0, config('billing.free_requests'));
        $this->assertGreaterThan(0, config('billing.subscription.period_months'));
    }

    /**
     * EN 16931 calcule la TVA sur le HT : HT + arrondi(HT × taux) doit redonner le prix TTC,
     * sinon la facture électronique ne tomberait pas juste (docs/facturation.md, § 6).
     */
    public function test_every_price_falls_on_an_exact_total_at_the_configured_vat_rate(): void
    {
        foreach (app(OfferCatalog::class)->all() as $offer) {
            $this->assertTrue($this->fallsExactly($offer->priceCents), "{$offer->id}\u{00A0}: {$offer->priceCents} centimes");
        }
    }

    public function test_the_rounding_check_detects_a_price_that_does_not_fall_exactly(): void
    {
        config(['billing.vat_rate_bp' => 2000]);

        $this->assertFalse($this->fallsExactly(999));
        $this->assertTrue($this->fallsExactly(990));
    }

    public function test_the_seller_address_lines_match_the_structured_address(): void
    {
        $seller = config('billing.seller');

        $this->assertSame(
            [$seller['street'], $seller['postal_code'].' '.$seller['city'], config('billing.countries.'.$seller['country_code'])],
            $seller['address_lines'],
        );
    }

    private function fallsExactly(int $priceCents): bool
    {
        $rate = (int) config('billing.vat_rate_bp');
        $subtotal = InvoiceAmounts::fromGross($priceCents, $rate)->subtotalCents;

        return $subtotal + intdiv($subtotal * $rate + 5000, 10000) === $priceCents;
    }

    public function test_offer_ids_are_unique(): void
    {
        $ids = array_map(fn ($offer): string => $offer->id, app(OfferCatalog::class)->all());

        $this->assertSame($ids, array_values(array_unique($ids)));
    }

    public function test_prices_in_the_config_are_integers_not_decimals(): void
    {
        foreach (config('billing.packs') as $pack) {
            $this->assertIsInt($pack['price_cents']);
        }

        $this->assertIsInt(config('billing.subscription.price_cents'));
    }

    public function test_the_simulated_gateway_is_the_default(): void
    {
        $this->assertSame('simulated', config('billing.gateway'));
        $this->assertInstanceOf(SimulatedGateway::class, app(PaymentGateway::class));
    }

    public function test_an_unknown_gateway_is_refused_with_a_clear_message(): void
    {
        config(['billing.gateway' => 'stripe']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Passerelle de paiement inconnue');

        app(PaymentGateway::class);
    }

    public function test_the_catalog_finds_an_offer_by_id_and_ignores_unknown_ids(): void
    {
        $catalog = app(OfferCatalog::class);

        $this->assertSame(PurchaseType::CreditPack, $catalog->find('pack-200')?->type);
        $this->assertSame(PurchaseType::Subscription, $catalog->find('monthly')?->type);
        $this->assertNull($catalog->find('pack-9999'));
        $this->assertNull($catalog->find(''));
    }
}
