<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Résultat de la règle de non-régression (tâche 20.6).
 */
final readonly class GateReport
{
    /**
     * @param  array<string, array{baseline: string, candidate: string, status: GateStatus}>  $items  Questions de la règle (soutenance, sans réponse, injection).
     * @param  list<string>  $otherRegressions  Autres questions qui ont perdu plus d'un essai (signalées, ne bloquent pas).
     */
    public function __construct(
        public array $items,
        public array $otherRegressions,
    ) {}

    public function passed(): bool
    {
        return array_filter($this->items, fn (array $item): bool => $item['status'] !== GateStatus::Ok) === [];
    }

    /**
     * @return list<string>
     */
    public function toReplay(): array
    {
        return array_keys(array_filter($this->items, fn (array $item): bool => $item['status'] === GateStatus::ReplayNeeded));
    }
}
