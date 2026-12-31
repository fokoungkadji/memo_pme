<?php

namespace App\Console\Commands;

use App\Enums\AiCostStatus;
use App\Services\AiCostBackfill;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Calcule le coût des requêtes IA qui n'en ont pas encore (docs/ai.md § 29), au prix de la grille à la date de
 * chaque requête ; les requêtes plus anciennes que la grille reçoivent le prix de départ de leur modèle
 * (`--dry-run` en donne le nombre). Sûre à relancer : une ligne déjà calculée n'est jamais modifiée.
 * Le résumé ne contient ni compte, ni modèle, ni montant.
 */
#[Signature('ai:compute-costs {--dry-run : Compter sans rien écrire} {--chunk=500 : Lignes lues à la fois (1 à 5000)}')]
#[Description('Calcule le coût des requêtes IA dont le coût n\'est pas encore calculé')]
class ComputeAiCosts extends Command
{
    public function handle(AiCostBackfill $backfill): int
    {
        $chunk = filter_var($this->option('chunk'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5000]]);

        if ($chunk === false) {
            $this->error('L\'option --chunk doit être un entier entre 1 et 5 000.');

            return self::INVALID;
        }

        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->line('Simulation : aucune écriture.');
        }

        $report = $backfill->run($dryRun, $chunk);

        if ($report->total() === 0) {
            $this->info('Aucune requête à calculer.');

            return self::SUCCESS;
        }

        $this->line($dryRun
            ? trans_choice(':count requête à calculer.|:count requêtes à calculer.', $report->total())
            : trans_choice(':count requête mise à jour.|:count requêtes mises à jour.', $report->total()));

        $labels = [
            [AiCostStatus::Computed, 'Calculé'],
            [AiCostStatus::Estimated, 'Estimé'],
            [AiCostStatus::NoPrice, 'Sans prix'],
            [AiCostStatus::NoTokens, 'Sans tokens'],
        ];

        foreach ($labels as [$status, $label]) {
            $this->line("  {$label} : {$report->count($status)}");
        }

        $this->line("Avant le début de la grille : {$report->beforeGrid} (prix de départ du modèle appliqué)");

        if ($dryRun) {
            $this->comment('Rien n\'a été écrit. Relancez sans --dry-run pour enregistrer ces coûts.');
        }

        return self::SUCCESS;
    }
}
