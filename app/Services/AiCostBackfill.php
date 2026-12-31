<?php

namespace App\Services;

use App\Models\AiPricing;
use App\Models\AiRequest;
use App\Support\AiCostBackfillReport;
use Carbon\CarbonImmutable;

/**
 * Calcule le coût des requêtes IA dont le coût n'est pas encore calculé (`cost_status` NULL : lignes
 * enregistrées avant le calcul du coût, ou calcul en panne). Utilisé par la commande `ai:compute-costs`.
 *
 * Règles (docs/ai.md § 29) :
 * - le prix est celui en vigueur à la date de la requête ;
 * - la grille commence au déploiement du calcul du coût : une requête plus ancienne que la première ligne de son
 *   modèle n'a aucun prix « en vigueur » à sa date, elle reçoit la première ligne du modèle (la grille de
 *   départ), et le rapport les compte à part ;
 * - les tokens sont ceux lus dans la réponse de l'API ; la requête n'a gardé ni le prompt ni le texte, donc
 *   aucune estimation : sans les deux compteurs, le coût reste vide (« sans tokens »), jamais 0 ;
 * - une ligne déjà calculée n'est jamais touchée (écriture conditionnelle sur `cost_status IS NULL`).
 */
class AiCostBackfill
{
    public function __construct(
        private readonly AiPriceList $prices,
        private readonly AiCostResolver $resolver,
    ) {}

    public function run(bool $dryRun, int $chunkSize = 500): AiCostBackfillReport
    {
        $report = AiCostBackfillReport::empty();
        /** @var array<string, AiPricing|null> $earliest */
        $earliest = [];

        $rows = AiRequest::query()
            ->whereNull('cost_status')
            ->select(['id', 'model', 'input_tokens', 'output_tokens', 'created_at'])
            ->lazyById($chunkSize);

        foreach ($rows as $row) {
            $pricing = $this->prices->priceFor($row->model, $row->created_at ?? CarbonImmutable::now());
            $beforeGrid = false;

            if ($pricing === null) {
                $key = AiPricing::normalizeModel($row->model);
                $earliest[$key] ??= $this->prices->earliestFor($row->model);
                $pricing = $earliest[$key];
                $beforeGrid = $pricing !== null;
            }

            $cost = $this->resolver->resolveWith($pricing, $row->input_tokens, $row->output_tokens);

            if (! $dryRun) {
                $written = AiRequest::query()
                    ->whereKey($row->id)
                    ->whereNull('cost_status')
                    ->update([
                        'estimated_cost_micros' => $cost->micros,
                        'cost_status' => $cost->status,
                        'ai_pricing_id' => $cost->pricingId,
                    ]);

                if ($written === 0) {
                    continue;
                }
            }

            $report = $report->with($cost->status, $beforeGrid);
        }

        return $report;
    }
}
