<?php

namespace App\Services;

use App\Enums\AiCostStatus;
use App\Models\AiPricing;
use App\Support\AiCost;
use Carbon\CarbonInterface;

/**
 * Calcule le coût estimé d'une requête IA à une date donnée (docs/ai.md § 26). C'est le coût de la
 * GÉNÉRATION seulement : les embeddings ne sont pas comptés (docs/ai.md § 26).
 *
 * Règles, dans cet ordre :
 * - aucun prix en vigueur pour le modèle : coût vide, état « no_price », quels que soient les tokens ;
 * - les deux compteurs lus dans la réponse de l'API : coût calculé (« computed ») ;
 * - sinon, des tokens estimés par l'appelant (réponse arrêtée ou coupée après du texte) : coût estimé
 *   (« estimated »), jamais présenté comme calculé ;
 * - sinon (échec, arrêt avant le premier mot) : coût vide, état « no_tokens ».
 *
 * Un seul compteur sur deux ne suffit pas : mieux vaut un coût vide qu'un coût faux de moitié.
 */
class AiCostResolver
{
    public function __construct(private readonly AiPriceList $prices) {}

    public function resolve(
        string $model,
        CarbonInterface $at,
        ?int $inputTokens,
        ?int $outputTokens,
        ?int $estimatedInputTokens = null,
        ?int $estimatedOutputTokens = null,
    ): AiCost {
        return $this->resolveWith(
            $this->prices->priceFor($model, $at),
            $inputTokens,
            $outputTokens,
            $estimatedInputTokens,
            $estimatedOutputTokens,
        );
    }

    /**
     * Les mêmes règles avec une ligne de prix déjà choisie par l'appelant (null = aucun prix). La commande
     * `ai:compute-costs` s'en sert pour appliquer la grille de départ aux requêtes plus anciennes qu'elle.
     */
    public function resolveWith(
        ?AiPricing $pricing,
        ?int $inputTokens,
        ?int $outputTokens,
        ?int $estimatedInputTokens = null,
        ?int $estimatedOutputTokens = null,
    ): AiCost {
        if ($pricing === null) {
            return new AiCost(null, AiCostStatus::NoPrice);
        }

        if ($inputTokens !== null && $outputTokens !== null) {
            return new AiCost($pricing->costMicros($inputTokens, $outputTokens), AiCostStatus::Computed, $pricing->id);
        }

        if ($estimatedInputTokens !== null && $estimatedOutputTokens !== null) {
            return new AiCost($pricing->costMicros($estimatedInputTokens, $estimatedOutputTokens), AiCostStatus::Estimated, $pricing->id);
        }

        return new AiCost(null, AiCostStatus::NoTokens, $pricing->id);
    }
}
