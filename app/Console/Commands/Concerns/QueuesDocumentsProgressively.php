<?php

namespace App\Console\Commands\Concerns;

use App\Models\Document;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Sleep;

/**
 * Mise en file progressive : un nouveau document n'est lancé que si moins de `--concurrency`
 * documents sont déjà en cours, pour ne pas saturer la file (une réindexation complète mettrait
 * sinon des centaines de jobs d'un coup devant les extractions et les factures). Barre de
 * progression, `--dry-run` (aucune écriture, seulement des nombres) et arrêt propre si aucune
 * place ne se libère (worker arrêté).
 *
 * La commande déclare : `{--dry-run}`, `{--concurrency=3}` et `{--max-wait=900}`.
 */
trait QueuesDocumentsProgressively
{
    private const int WAIT_POLL_SECONDS = 2;

    /**
     * @param  Builder<Document>  $query  documents à traiter (seuls les identifiants sont lus)
     * @param  Closure(Document): bool  $queue  met le document en file ; faux = refusé (ignoré)
     * @param  Closure(): int  $inFlight  nombre de documents déjà en cours de traitement
     * @return int code de sortie
     */
    protected function queueProgressively(Builder $query, Closure $queue, Closure $inFlight, string $verb): int
    {
        $concurrency = $this->positiveOption('concurrency', 3);
        $maxWait = $this->positiveOption('max-wait', 900);

        /** @var list<int> $ids */
        $ids = (clone $query)->orderBy('id')->pluck('id')->all();
        $total = count($ids);

        if ($this->option('dry-run')) {
            $this->info("[simulation] {$total} document(s) seraient {$verb} (aucune écriture).");
            $this->line($ids === [] ? '' : 'Identifiants : '.implode(', ', array_slice($ids, 0, 20)).($total > 20 ? ', …' : ''));

            return self::SUCCESS;
        }

        if ($total === 0) {
            $this->info('Aucun document à traiter.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $queued = 0;
        $skipped = 0;

        foreach ($ids as $position => $id) {
            if (! $this->waitForFreeSlot($inFlight, $concurrency, $maxWait)) {
                $bar->clear();
                $this->error('Aucune place ne se libère (worker arrêté ou file bloquée) : '.($total - $position).' document(s) restent à traiter. Relancez la commande plus tard.');

                return self::FAILURE;
            }

            $document = Document::query()->find($id);

            if ($document !== null && $queue($document)) {
                $queued++;
            } else {
                $skipped++;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("{$queued} document(s) mis en file, {$skipped} ignoré(s) (déjà en cours, supprimés ou refusés).");

        return self::SUCCESS;
    }

    /**
     * @param  Closure(): int  $inFlight
     */
    private function waitForFreeSlot(Closure $inFlight, int $concurrency, int $maxWait): bool
    {
        $deadline = now()->addSeconds($maxWait);

        while ($inFlight() >= $concurrency) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                return false;
            }

            Sleep::sleep(self::WAIT_POLL_SECONDS);
        }

        return true;
    }

    private function positiveOption(string $name, int $default): int
    {
        $value = $this->option($name);

        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }
}
