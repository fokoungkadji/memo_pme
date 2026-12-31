<?php

namespace App\Support;

use App\Enums\AiCostStatus;

/**
 * Résultat du calcul du coût d'une requête IA (docs/ai.md § 26), immuable : un montant en micro-euros
 * (un entier, jamais de virgule flottante) ou vide, son état et la ligne de la grille qui a servi.
 * Le montant n'est présent que pour les états « calculé » et « estimé ».
 */
final readonly class AiCost
{
    public function __construct(
        public ?int $micros,
        public AiCostStatus $status,
        public ?int $pricingId = null,
    ) {}
}
