<?php

namespace App\Services;

use App\Enums\PurchaseType;
use App\Support\NumberFormat;
use App\Support\Offer;

/**
 * Lit les offres dans `config/billing.php` (packs de crédits et abonnement).
 */
class OfferCatalog
{
    /**
     * @return list<Offer>
     */
    public function packs(): array
    {
        $packs = [];

        /** @var array<string, array{label: string, requests: int, price_cents: int}> $configured */
        $configured = config('billing.packs');

        foreach ($configured as $id => $pack) {
            $packs[] = new Offer((string) $id, PurchaseType::CreditPack, $pack['label'], $pack['requests'], $pack['price_cents']);
        }

        return $packs;
    }

    public function subscription(): Offer
    {
        /** @var array{id: string, label: string, requests_per_period: int, price_cents: int} $subscription */
        $subscription = config('billing.subscription');

        return new Offer($subscription['id'], PurchaseType::Subscription, $subscription['label'], $subscription['requests_per_period'], $subscription['price_cents']);
    }

    /**
     * « par mois » ou « tous les 3 mois », d'après la période de l'abonnement.
     */
    public function subscriptionPeriodLabel(): string
    {
        $months = (int) config('billing.subscription.period_months');

        return $months === 1 ? 'par mois' : 'tous les '.NumberFormat::integer($months)."\u{00A0}mois";
    }

    public function freeRequestsLabel(): string
    {
        $requests = (int) config('billing.free_requests');

        return NumberFormat::integer($requests)."\u{00A0}".($requests > 1 ? 'requêtes offertes' : 'requête offerte');
    }

    /**
     * @return list<Offer>
     */
    public function all(): array
    {
        return [...$this->packs(), $this->subscription()];
    }

    public function find(string $id): ?Offer
    {
        foreach ($this->all() as $offer) {
            if ($offer->id === $id) {
                return $offer;
            }
        }

        return null;
    }
}
