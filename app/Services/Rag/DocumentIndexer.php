<?php

namespace App\Services\Rag;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiInvalidResponseException;
use App\Ai\Exceptions\AiProviderException;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Models\Document;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Les trois étapes de l'indexation d'un document (jobs StartDocumentIndexing et
 * EmbedDocumentChunks) : préparer, calculer un lot d'embeddings, publier.
 *
 * Un « passage » (`indexing_run`) est un identifiant tiré au démarrage. Les morceaux
 * et leurs vecteurs s'accumulent dans `document_chunk_drafts` ; `document_chunks`
 * (ce que lit la recherche) n'est modifié qu'à la toute fin, en une transaction, par
 * publish(). Toute écriture vérifie que le passage est toujours le bon : un document
 * supprimé ou réindexé entre-temps arrête les anciens jobs sans erreur.
 *
 * Aucune méthode ne cite le contenu du document dans une erreur ou un journal, et
 * les erreurs de base de données sont remplacées par un message sans valeurs (le
 * texte d'une requête SQL contiendrait les morceaux).
 */
class DocumentIndexer
{
    private const int DRAFT_INSERT_SIZE = 100;

    public function __construct(
        private readonly TextChunker $chunker,
        private readonly ChunkEmbeddingText $embeddingText,
        private readonly IndexingTimer $timer,
    ) {}

    /**
     * Réserve le document pour ce passage, le découpe et écrit les brouillons.
     * Faux si le document n'existe plus, n'est pas extrait, ou est déjà indexé par un autre passage.
     */
    public function prepare(int $documentId, string $run): bool
    {
        $prepared = $this->guard(function () use ($documentId, $run): bool {
            $claimed = Document::query()
                ->whereKey($documentId)
                ->where('extraction_status', ExtractionStatus::Completed->value)
                ->where(fn ($query) => $query
                    ->where('indexing_status', '!=', IndexingStatus::Processing->value)
                    ->orWhere('indexing_run', $run))
                ->update([
                    'indexing_status' => IndexingStatus::Processing->value,
                    'indexing_failure' => null,
                    'indexing_processed' => 0,
                    'indexing_total' => null,
                    'indexing_run' => $run,
                ]);

            // MariaDB compte 0 ligne modifiée quand les valeurs sont identiques : le passage réservé par
            // IndexingDispatcher la même seconde (même `updated_at`) ne change rien. Tester l'existence,
            // pas `update() === 1` : sinon le job s'arrête en silence et le document reste « en cours ».
            if ($claimed !== 1 && ! $this->ownsRun($documentId, $run)) {
                return false;
            }

            $chunks = $this->chunker->chunk((string) Document::query()->whereKey($documentId)->value('extracted_text'));

            if ($chunks === []) {
                $this->fail($documentId, $run, IndexingFailure::NoContent);

                return false;
            }

            return DB::transaction(function () use ($documentId, $run, $chunks): bool {
                $document = $this->lockCurrentRun($documentId, $run);

                if ($document === null) {
                    return false;
                }

                DB::table('document_chunk_drafts')->where('document_id', $documentId)->delete();

                foreach (array_chunk($chunks, self::DRAFT_INSERT_SIZE) as $batch) {
                    DB::table('document_chunk_drafts')->insert(array_map(fn ($chunk): array => [
                        'document_id' => $documentId,
                        'user_id' => $document->user_id,
                        'run_id' => $run,
                        'position' => $chunk->index,
                        'content' => $chunk->content,
                        'start_offset' => $chunk->start,
                        'end_offset' => $chunk->end,
                        'section' => $chunk->section,
                        'table_header' => $chunk->tableHeader,
                    ], $batch));
                }

                Document::query()->whereKey($documentId)->update(['indexing_total' => count($chunks)]);

                return true;
            });
        });

        if ($prepared) {
            // Les calculs d'embeddings commencent : point de départ de l'estimation du temps restant.
            try {
                $this->timer->markStarted($run);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $prepared;
    }

    /**
     * Calcule l'embedding des prochains morceaux sans vecteur (un seul appel au modèle).
     * Une reprise après erreur recommence donc là où le passage s'était arrêté.
     *
     * @return int|null Morceaux restant à calculer, ou null si ce passage n'est plus le bon.
     */
    public function embedBatch(int $documentId, string $run, EmbeddingGenerator $embeddings, int $size): ?int
    {
        if ($this->currentRun($documentId, $run) === null) {
            return null;
        }

        $rows = DB::table('document_chunk_drafts')
            ->where('run_id', $run)
            ->whereNull('embedding')
            ->orderBy('position')
            ->limit($size)
            ->get(['id', 'content', 'section', 'table_header']);

        if ($rows->isEmpty()) {
            return 0;
        }

        $result = $embeddings->embedMany($rows->map(
            fn (object $row): string => $this->embeddingText->build($row->content, $row->section, $row->table_header),
        )->all());

        if (count($result->vectors) !== $rows->count()) {
            throw AiInvalidResponseException::vectorCountMismatch('embeddings', $rows->count(), count($result->vectors));
        }

        return $this->guard(function () use ($documentId, $run, $rows, $result): ?int {
            return DB::transaction(function () use ($documentId, $run, $rows, $result): ?int {
                foreach ($rows->values() as $index => $row) {
                    // Valeurs liées : le vecteur ne fait jamais partie du texte de la requête.
                    DB::update(
                        'UPDATE document_chunk_drafts SET embedding = VEC_FromText(?), embedding_model = ? WHERE id = ? AND run_id = ?',
                        [json_encode($result->vectors[$index], JSON_THROW_ON_ERROR), $result->model, $row->id, $run],
                    );
                }

                $updated = DB::update(
                    'UPDATE documents SET indexing_processed = (SELECT COUNT(*) FROM document_chunk_drafts WHERE run_id = ? AND embedding IS NOT NULL), updated_at = ? WHERE id = ? AND indexing_run = ?',
                    [$run, now()->toDateTimeString(), $documentId, $run],
                );

                // Document supprimé ou passage remplacé pendant le calcul : on abandonne.
                return $updated === 1 ? $this->remaining($run) : null;
            });
        });
    }

    /**
     * Remplace les morceaux du document par ceux du brouillon, en une transaction :
     * la recherche voit les anciens morceaux ou les nouveaux, jamais un mélange.
     *
     * Un morceau dont le texte et la place n'ont pas changé garde son identifiant
     * (seuls son vecteur et son contexte sont mis à jour) : les sources déjà citées
     * par d'anciennes réponses restent valables. Un morceau modifié ou en trop est supprimé, un
     * nouveau est ajouté ; la source d'une ancienne réponse qui pointait vers un morceau supprimé
     * garde son titre, son numéro et ses positions et perd seulement son lien (`message_sources`
     * passe à NULL, l'affichage dit « Ce passage a changé depuis la réponse »).
     *
     * @return bool|null Vrai si publié, faux s'il reste des morceaux sans vecteur, null si ce passage n'est plus le bon.
     */
    public function publish(int $documentId, string $run): ?bool
    {
        return $this->guard(fn (): ?bool => DB::transaction(function () use ($documentId, $run): ?bool {
            if ($this->lockCurrentRun($documentId, $run) === null) {
                return null;
            }

            if ($this->remaining($run) > 0) {
                return false;
            }

            // Aucun brouillon : il n'y a rien à publier, et remplacer les morceaux par rien effacerait l'index du document.
            if (! DB::table('document_chunk_drafts')->where('run_id', $run)->exists()) {
                return null;
            }

            $now = now()->toDateTimeString();

            // Comparaison binaire : la collation du texte ignore la casse et les accents.
            DB::delete(
                'DELETE c FROM document_chunks c LEFT JOIN document_chunk_drafts d ON d.run_id = ? AND d.position = c.position '
                .'AND d.content = c.content COLLATE utf8mb4_bin AND d.start_offset = c.start_offset AND d.end_offset = c.end_offset '
                .'WHERE c.document_id = ? AND d.id IS NULL',
                [$run, $documentId],
            );

            DB::update(
                'UPDATE document_chunks c JOIN document_chunk_drafts d ON d.run_id = ? AND d.position = c.position '
                .'SET c.section = d.section, c.table_header = d.table_header, c.embedding = d.embedding, '
                .'c.embedding_model = d.embedding_model, c.updated_at = ? WHERE c.document_id = ?',
                [$run, $now, $documentId],
            );

            DB::insert(
                'INSERT INTO document_chunks (document_id, user_id, position, content, start_offset, end_offset, section, table_header, embedding, embedding_model, created_at, updated_at) '
                .'SELECT d.document_id, d.user_id, d.position, d.content, d.start_offset, d.end_offset, d.section, d.table_header, d.embedding, d.embedding_model, ?, ? '
                .'FROM document_chunk_drafts d WHERE d.run_id = ? AND NOT EXISTS '
                .'(SELECT 1 FROM document_chunks c WHERE c.document_id = d.document_id AND c.position = d.position)',
                [$now, $now, $run],
            );

            DB::table('document_chunk_drafts')->where('document_id', $documentId)->delete();

            Document::query()->whereKey($documentId)->update([
                'indexing_status' => IndexingStatus::Completed->value,
                'indexing_failure' => null,
                'indexing_processed' => DB::raw('indexing_total'),
                'indexing_run' => null,
                'indexed_at' => now(),
            ]);

            return true;
        }));
    }

    /**
     * Marque l'échec du passage et efface son brouillon. Les morceaux déjà publiés
     * ne sont pas touchés. Sans effet si le passage n'est plus le bon.
     */
    public function fail(int $documentId, ?string $run, IndexingFailure $failure, ?Throwable $exception = null): void
    {
        $query = Document::query()->whereKey($documentId)->where('indexing_status', IndexingStatus::Processing->value);

        if ($run !== null) {
            $query->where('indexing_run', $run);
        }

        if ($query->update([
            'indexing_status' => IndexingStatus::Failed->value,
            'indexing_failure' => $failure->value,
            'indexing_run' => null,
        ]) !== 1) {
            return;
        }

        if ($run !== null) {
            DB::table('document_chunk_drafts')->where('run_id', $run)->delete();
        }

        // Ni le contenu du document ni le message d'une erreur de base de données (qui citerait ses valeurs).
        Log::warning('Indexation du document impossible.', array_filter([
            'document_id' => $documentId,
            'failure' => $failure->value,
            'exception' => $exception === null ? null : $exception::class,
            'ai_error' => $exception instanceof AiProviderException ? $exception->kind() : null,
            'ai_status' => $exception instanceof AiProviderException ? $exception->status : null,
            'ai_attempts' => $exception instanceof AiProviderException ? $exception->attempts : null,
        ], fn (mixed $value): bool => $value !== null));
    }

    private function ownsRun(int $documentId, string $run): bool
    {
        return Document::query()
            ->whereKey($documentId)
            ->where('extraction_status', ExtractionStatus::Completed->value)
            ->where('indexing_status', IndexingStatus::Processing->value)
            ->where('indexing_run', $run)
            ->exists();
    }

    private function currentRun(int $documentId, string $run): ?Document
    {
        return Document::query()
            ->select(['id', 'user_id'])
            ->whereKey($documentId)
            ->where('indexing_run', $run)
            ->where('indexing_status', IndexingStatus::Processing->value)
            ->first();
    }

    private function lockCurrentRun(int $documentId, string $run): ?Document
    {
        return Document::query()
            ->select(['id', 'user_id'])
            ->whereKey($documentId)
            ->where('indexing_run', $run)
            ->where('indexing_status', IndexingStatus::Processing->value)
            ->lockForUpdate()
            ->first();
    }

    private function remaining(string $run): int
    {
        return DB::table('document_chunk_drafts')->where('run_id', $run)->whereNull('embedding')->count();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function guard(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (QueryException $exception) {
            throw new RuntimeException('Erreur de base de données pendant l’indexation (code '.$exception->getCode().').');
        }
    }
}
