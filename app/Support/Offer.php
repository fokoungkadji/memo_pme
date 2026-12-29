<?php

namespace App\Support;

use App\Enums\PurchaseType;

/**
 * Offre de `config/billing.php`, telle que le serveur la connaît : le navigateur
 * n'envoie que son identifiant.
 */
final readonly class Offer
{
    public function __construct(
        public string $id,
        public PurchaseType $type,
        public string $label,
        public int $requests,
        public int $priceCents,
    ) {}

    public function formattedPrice(): string
    {
        return Money::format($this->priceCents, (string) config('billing.currency'));
    }

    /**
     * Prix d'une requête, arrondi au centime : un ordre de grandeur, jamais un montant facturé.
     */
    public function formattedUnitPrice(): string
    {
        return Money::format((int) round($this->priceCents / $this->requests), (string) config('billing.currency'));
    }
}
