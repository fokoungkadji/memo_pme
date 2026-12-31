<?php

namespace App\Support;

use App\Models\User;

/**
 * Totaux d'un compte (docs/ai.md § 27). `user` est vide pour les comptes supprimés, regroupés ensemble
 * (`ai_requests.user_id` passe à NULL à la suppression du compte).
 */
final readonly class AiCostUserGroup extends AiCostTotals
{
    public function __construct(public ?User $user, AiCostTotals $totals)
    {
        parent::__construct(
            $totals->requests,
            $totals->inputTokens,
            $totals->outputTokens,
            $totals->costMicros,
            $totals->withoutCost,
            $totals->estimatedCost,
        );
    }
}
