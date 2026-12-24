<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\QueuesDocumentsProgressively;
use App\Console\Commands\Concerns\SelectsDocuments;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Services\Rag\IndexingDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Réindexe des documents (nouveau découpage, nouveau modèle d'embeddings). Les anciens morceaux
 * restent cherchables jusqu'à la publication du nouveau passage. `--stale` ne retient que les
 * documents qui ont au moins un morceau d'un autre modèle d'embeddings que `EMBED_MODEL`.
 */
#[Signature('documents:reindex {--document= : Numéro d’un document} {--user= : Numéro d’un compte} {--all : Tous les documents} {--stale : Seulement les documents ayant un morceau d’un ancien modèle d’embeddings} {--dry-run : Affiche ce qui serait fait, sans rien écrire} {--concurrency=3 : Documents indexés en même temps} {--max-wait=900 : Secondes d’attente d’une place avant d’abandonner}')]
#[Description('Réindexe un document, un compte ou tous les documents')]
class ReindexDocuments extends Command
{
    use QueuesDocumentsProgressively;
    use SelectsDocuments;

    public function handle(IndexingDispatcher $dispatcher): int
    {
        $query = $this->selectDocuments();

        if ($query === null) {
            return self::INVALID;
        }

        $query->where('extraction_status', ExtractionStatus::Completed->value)
            ->where('indexing_status', '!=', IndexingStatus::Processing->value);

        if ($this->option('stale')) {
            $model = (string) config('ai.embeddings.model');
            $query->whereHas('chunks', fn ($chunks) => $chunks->where('embedding_model', '!=', $model));
        }

        $this->explainLeftAsideDocument($query, $this->option('stale') ? 'n’a aucun morceau d’un ancien modèle d’embeddings' : null);

        return $this->queueProgressively(
            $query,
            fn (Document $document): bool => $dispatcher->start($document, [IndexingStatus::Pending, IndexingStatus::Completed, IndexingStatus::Failed]),
            fn (): int => Document::query()->where('indexing_status', IndexingStatus::Processing->value)->count(),
            'réindexés',
        );
    }
}
