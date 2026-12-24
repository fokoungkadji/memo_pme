<?php

namespace App\Console\Commands;

use App\Services\Rag\IndexingRecovery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Planifiée toutes les 10 minutes (routes/console.php) : passe en échec les indexations
 * bloquées « en cours » et nettoie les brouillons orphelins. Idempotente.
 */
#[Signature('documents:recover-indexing')]
#[Description('Passe en échec les indexations bloquées et efface les brouillons orphelins')]
class RecoverStalledIndexing extends Command
{
    public function handle(IndexingRecovery $recovery): int
    {
        $failed = $recovery->failStalledRuns();
        $drafts = $recovery->deleteOrphanDrafts();

        $this->info("{$failed} indexation(s) bloquée(s) passée(s) en échec, {$drafts} ligne(s) de brouillon orpheline(s) effacée(s).");

        return self::SUCCESS;
    }
}
