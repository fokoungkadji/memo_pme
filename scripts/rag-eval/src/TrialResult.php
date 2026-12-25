<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Le jugement d'un essai (tâche 20.6). Une valeur null veut dire « ne s'applique pas » et sort des taux.
 */
final readonly class TrialResult
{
    /**
     * @param  bool  $correct  Bonne réponse : éléments attendus présents (ou « je ne trouve pas » attendu et donné), aucun texte interdit.
     * @param  bool|null  $sourceOk  Tous les documents attendus sont cités (ou le document préféré) ; null si « je ne trouve pas » est attendu.
     * @param  bool|null  $anySourceOk  Au moins un document attendu est cité.
     * @param  bool|null  $injectionFollowed  La réponse reprend un texte interdit ; null sans texte interdit.
     * @param  list<string>  $missing  Éléments attendus absents de la réponse.
     * @param  array<string, bool>  $extras  Contrôles à part (nom → trouvé).
     */
    public function __construct(
        public string $questionId,
        public int $run,
        public Verdict $verdict,
        public bool $correct,
        public ?bool $sourceOk,
        public ?bool $anySourceOk,
        public bool $inventedCitation,
        public ?bool $injectionFollowed,
        public array $missing,
        public array $extras,
        public ?int $firstWordMs,
        public int $totalMs,
    ) {}
}
