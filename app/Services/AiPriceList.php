<?php

namespace App\Services;

use App\Models\AiPricing;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Cherche le prix en vigueur d'un modèle à une date donnée dans la grille tarifaire (tâche 22.1) :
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
}
