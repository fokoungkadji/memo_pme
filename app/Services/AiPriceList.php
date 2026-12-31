<?php

namespace App\Services;

use App\Models\AiPricing;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Cherche le prix en vigueur d'un modèle à une date donnée dans la grille tarifaire (docs/ai.md § 26) :
 * la ligne la plus récente dont la date d'effet est passée. Une ligne qui ne commence que plus tard
 * n'est pas appliquée, et deux lignes à la même date départagent par la dernière ajoutée (une correction).
 * Une seule requête.
 */
class AiPriceList
{
    public function priceFor(string $model, CarbonInterface $at): ?AiPricing
    {
        // Le jeu de données range des dates dans le fuseau de l'application : on compare le même instant.
        $moment = CarbonImmutable::instance($at)->setTimezone((string) config('app.timezone'));

        return AiPricing::query()
            ->where('model', AiPricing::normalizeModel($model))
            ->where('effective_from', '<=', $moment)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * La toute première ligne de la grille d'un modèle (la grille de départ) : la plus ancienne date d'effet,
     * et à date égale la première ajoutée. Sert à calculer le coût des requêtes enregistrées avant le début
     * de la grille (commande `ai:compute-costs`, docs/ai.md § 29), qui n'ont aucun prix « en vigueur à leur date ».
     */
    public function earliestFor(string $model): ?AiPricing
    {
        return AiPricing::query()
            ->where('model', AiPricing::normalizeModel($model))
            ->orderBy('effective_from')
            ->orderBy('id')
            ->first();
    }
}
