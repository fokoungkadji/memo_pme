<?php

namespace App\Console\Commands;

use App\Enums\ExtractionStatus;
use App\Jobs\ExtractDocumentText;
use App\Models\Document;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Remet en file les extractions oubliées (planifiée toutes les 10 minutes,
 * routes/console.php) :
 * - documents « en attente » depuis plus longtemps qu'un job normal : déposés avant
 *   l'extraction automatique, ou job perdu (file vidée, file indisponible au moment du dépôt) ;
 * - documents bloqués « en cours » : le job a disparu sans appeler failed() (file
 *   vidée après la mort du worker, base injoignable à ce moment-là).
 *
 * Un job en double est sans effet : le job ne traite qu'un document encore en attente.
 */
#[Signature('documents:extract-pending')]
#[Description('Relance l’extraction du texte des documents restés en attente ou bloqués en cours')]
class ExtractPendingDocuments extends Command
{
    private const CHUNK_SIZE = 100;

    public function handle(): int
    {
        $cutoff = $this->forgottenSince();
        $stuckIds = $this->restartStuckDocuments($cutoff);
        $queued = 0;

        Document::query()
            ->select(['id'])
            ->where('extraction_status', ExtractionStatus::Pending->value)
            ->where(fn ($query) => $query->where('updated_at', '<', $cutoff)->orWhereIn('id', $stuckIds))
            ->chunkById(self::CHUNK_SIZE, function (Collection $documents) use (&$queued): void {
                foreach ($documents as $document) {
                    ExtractDocumentText::dispatch($document);
                    $queued++;
                }
            });

        $this->info($queued > 1
            ? "{$queued} documents remis dans la file d’extraction."
            : "{$queued} document remis dans la file d’extraction.");

        return self::SUCCESS;
    }

    /**
     * Au-delà de ce moment, un job aurait dû finir : délai du job, plus le temps que
     * met la file à reprendre un job dont le worker est mort.
     */
    private function forgottenSince(): Carbon
    {
        return now()->subSeconds(
            (int) config('documents.extraction.timeout_seconds') + (int) config('queue.connections.database.retry_after')
        );
    }

    /**
     * Repasse « en attente » les documents bloqués « en cours ».
     *
     * @return list<int> leurs identifiants
     */
    private function restartStuckDocuments(Carbon $cutoff): array
    {
        /** @var list<int> $stuckIds */
        $stuckIds = Document::query()
            ->where('extraction_status', ExtractionStatus::Processing->value)
            ->where('updated_at', '<', $cutoff)
            ->pluck('id')
            ->all();

        if ($stuckIds !== []) {
            Document::query()
                ->whereIn('id', $stuckIds)
                ->where('extraction_status', ExtractionStatus::Processing->value)
                ->update(['extraction_status' => ExtractionStatus::Pending->value]);
        }

        return $stuckIds;
    }
}
