<?php

namespace App\Support;

use App\Enums\AiCostStatus;

/**
 * Résultat d'un passage de `ai:compute-costs` (docs/ai.md § 29), immuable : combien de requêtes ont (ou auraient,
 * en simulation) chaque état de coût, et combien ont reçu le prix de départ de la grille parce qu'elles sont
 * plus anciennes que sa première ligne.
 */
final readonly class AiCostBackfillReport
{
    /**
     * @param  array<string, int>  $byStatus  nombre de requêtes par valeur de `AiCostStatus`
     */
    public function __construct(
        public array $byStatus,
        public int $beforeGrid,
    ) {}

    public static function empty(): self
    {
        return new self(array_fill_keys(array_column(AiCostStatus::cases(), 'value'), 0), 0);
    }

    public function with(AiCostStatus $status, bool $beforeGrid): self
    {
        $byStatus = $this->byStatus;
        $byStatus[$status->value] = ($byStatus[$status->value] ?? 0) + 1;

        return new self($byStatus, $this->beforeGrid + ($beforeGrid ? 1 : 0));
    }

    public function total(): int
    {
        return array_sum($this->byStatus);
    }

    public function count(AiCostStatus $status): int
    {
        return $this->byStatus[$status->value] ?? 0;
    }
}
