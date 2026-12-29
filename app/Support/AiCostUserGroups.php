<?php

namespace App\Support;

/**
 * Les comptes qui coûtent le plus (au plus dix) et le reste regroupé (`others`, vide quand tout tient
 * dans le haut du classement ; `othersGroupCount` = nombre de groupes qu'il contient).
 */
final readonly class AiCostUserGroups
{
    /**
     * @param  list<AiCostUserGroup>  $top
     */
    public function __construct(
        public array $top,
        public ?AiCostTotals $others,
        public int $othersGroupCount,
    ) {}
}
