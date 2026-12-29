<?php

namespace App\Enums;

/**
 * Mesure du graphique par jour de la page « Coûts IA » (tâche 22.4). La valeur est celle du paramètre
 * d'adresse `mesure`.
 */
enum CostChartMetric: string
{
    case Cost = 'cout';
    case Requests = 'requetes';

    /**
     * La mesure demandée dans l'adresse ; toute autre valeur retombe sur le coût.
     */
    public static function fromQuery(string $value): self
    {
        return self::tryFrom($value) ?? self::Cost;
    }
}
