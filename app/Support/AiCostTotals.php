<?php

namespace App\Support;

/**
 * Totaux d'un ensemble de requêtes IA (docs/ai.md § 27). `costMicros` ne compte QUE les coûts connus :
 * une requête sans coût (`withoutCost`) n'y vaut jamais 0, elle est comptée à part pour que le total
 * ne soit pas présenté comme complet. `estimatedCost` : requêtes dont le coût vient de tokens estimés.
 */
readonly class AiCostTotals
{
    public function __construct(
        public int $requests = 0,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $costMicros = 0,
        public int $withoutCost = 0,
        public int $estimatedCost = 0,
    ) {}

    /**
     * Vrai quand au moins une requête a un coût : sinon le total vaut « inconnu », pas 0 €.
     */
    public function hasKnownCost(): bool
    {
        return $this->requests > $this->withoutCost;
    }

    public function minus(self $other): self
    {
        return new self(
            max(0, $this->requests - $other->requests),
            max(0, $this->inputTokens - $other->inputTokens),
            max(0, $this->outputTokens - $other->outputTokens),
            max(0, $this->costMicros - $other->costMicros),
            max(0, $this->withoutCost - $other->withoutCost),
            max(0, $this->estimatedCost - $other->estimatedCost),
        );
    }

    public function plus(self $other): self
    {
        return new self(
            $this->requests + $other->requests,
            $this->inputTokens + $other->inputTokens,
            $this->outputTokens + $other->outputTokens,
            $this->costMicros + $other->costMicros,
            $this->withoutCost + $other->withoutCost,
            $this->estimatedCost + $other->estimatedCost,
        );
    }

    /**
     * @param  object{requests: mixed, input_tokens: mixed, output_tokens: mixed, cost_micros: mixed, without_cost: mixed, estimated_cost: mixed}  $row
     */
    public static function fromRow(object $row): self
    {
        return new self(
            (int) $row->requests,
            (int) $row->input_tokens,
            (int) $row->output_tokens,
            (int) $row->cost_micros,
            (int) $row->without_cost,
            (int) $row->estimated_cost,
        );
    }
}
