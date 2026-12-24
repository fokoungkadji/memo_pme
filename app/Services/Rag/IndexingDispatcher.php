<?php

namespace App\Services\Rag;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Jobs\StartDocumentIndexing;
use App\Models\Document;
use Illuminate\Support\Str;
use Throwable;

/**
 * Lance un nouveau passage d'indexation pour un document déjà extrait : « Réessayer
 * l'indexation », commandes `documents:index-pending` et `documents:reindex`, bouton de
 * l'espace admin.
 *
 * Le passage est réservé tout de suite (mise à jour conditionnelle) : la page montre « en cours »
 * sans attendre le worker, et deux lancements simultanés ne partent qu'une fois. Les morceaux déjà
 * publiés restent cherchables jusqu'au remplacement.
 */
class IndexingDispatcher
{
    /**
     * @param  list<IndexingStatus>  $from  états dont le document peut partir
     * @return bool faux si le document n'est pas extrait, a déjà un passage en cours ou n'est pas dans un des états demandés ;
     *              faux aussi si la file refuse le job (l'état d'origine est alors rétabli)
     */
    public function start(Document $document, array $from): bool
    {
        $run = (string) Str::uuid();
        $previous = [
            'indexing_status' => $document->indexing_status->value,
            'indexing_failure' => $document->indexing_failure?->value,
            'indexing_processed' => $document->indexing_processed,
            'indexing_total' => $document->indexing_total,
        ];

        $reserved = Document::query()
            ->whereKey($document->getKey())
            ->where('extraction_status', ExtractionStatus::Completed->value)
            ->whereIn('indexing_status', array_map(fn (IndexingStatus $status): string => $status->value, $from))
            ->update([
                'indexing_status' => IndexingStatus::Processing->value,
                'indexing_failure' => null,
                'indexing_processed' => 0,
                'indexing_total' => null,
                'indexing_run' => $run,
            ]);

        if ($reserved !== 1) {
            return false;
        }

        try {
            StartDocumentIndexing::dispatch($document->getKey(), $run);
        } catch (Throwable $exception) {
            // La file refuse le job : le document retrouve son état, le bouton ou la commande restent disponibles.
            Document::query()->whereKey($document->getKey())->where('indexing_run', $run)->update([
                ...$previous,
                'indexing_failure' => $previous['indexing_failure'] ?? ($previous['indexing_status'] === IndexingStatus::Failed->value ? IndexingFailure::Unknown->value : null),
                'indexing_run' => null,
            ]);
            report($exception);

            return false;
        }

        return true;
    }
}
