<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\QueuesDocumentsProgressively;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Services\Rag\IndexingDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Indexe les documents extraits mais jamais indexés (déposés avant
 * l'indexation automatique, ou dont la mise en file a échoué). Les documents en échec
 * d'indexation restent à « Réessayer » ou à
 * `documents:reindex`.
 */
#[Signature('documents:index-pending {--dry-run : Affiche ce qui serait fait, sans rien écrire} {--concurrency=3 : Documents indexés en même temps} {--max-wait=900 : Secondes d’attente d’une place avant d’abandonner}')]
#[Description('Indexe les documents extraits mais jamais indexés')]
class IndexPendingDocuments extends Command
{
    use QueuesDocumentsProgressively;

    public function handle(IndexingDispatcher $dispatcher): int
    {
        $query = Document::query()
            ->where('extraction_status', ExtractionStatus::Completed->value)
            ->where('indexing_status', IndexingStatus::Pending->value)
            ->whereNull('indexed_at');

        return $this->queueProgressively(
            $query,
            fn (Document $document): bool => $dispatcher->start($document, [IndexingStatus::Pending]),
            fn (): int => Document::query()->where('indexing_status', IndexingStatus::Processing->value)->count(),
            'indexés',
        );
    }
}
