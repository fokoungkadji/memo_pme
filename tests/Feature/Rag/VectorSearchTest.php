<?php

namespace Tests\Feature\Rag;

use App\Enums\DocumentDateSource;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use App\Services\Rag\ChunkMatch;
use App\Services\Rag\VectorSearch;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VectorSearchTest extends TestCase
{
    use RefreshDatabase;

    private int $dimensions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dimensions = (int) config('ai.embeddings.dim');
    }

    public function test_chunks_come_back_nearest_first_with_their_cosine_distance(): void
    {
        $document = Document::factory()->indexed()->create();
        $far = $this->chunk($document, $this->axis(1), position: 0);
        $near = $this->chunk($document, $this->axis(0), position: 1);
        $middle = $this->chunk($document, $this->mix(0, 1), position: 2);

        $matches = $this->search($document->user, $this->axis(0), 3);

        $this->assertSame([$near->id, $middle->id, $far->id], $this->ids($matches));
        $this->assertEqualsWithDelta(0.0, $matches[0]->distance, 1e-6);
        $this->assertEqualsWithDelta(1 - M_SQRT1_2, $matches[1]->distance, 1e-6);
        $this->assertEqualsWithDelta(1.0, $matches[2]->distance, 1e-6);
    }

    public function test_a_distance_is_never_negative_even_for_the_same_vector(): void
    {
        $document = Document::factory()->indexed()->create();

        // Un vecteur normalisé relu en texte (VEC_ToText) diffère du float32 stocké au dernier chiffre près :
        // la distance cosinus calculée par MariaDB tombe alors une fois sur deux juste sous zéro.
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $vector = $this->randomVector();
            $norm = sqrt(array_sum(array_map(fn (float $value): float => $value * $value, $vector)));
            $vector = array_map(fn (float $value): float => $value / $norm, $vector);
            DocumentChunk::query()->where('document_id', $document->id)->delete();
            $chunk = $this->chunk($document, $vector);
            $storedText = (string) DB::selectOne('SELECT VEC_ToText(embedding) AS v FROM document_chunks WHERE id = ?', [$chunk->id])->v;

            $distance = $this->search($document->user, json_decode($storedText, true), 1)[0]->distance;

            $this->assertGreaterThanOrEqual(0.0, $distance);
            $this->assertStringStartsNotWith('-', (string) $distance);
        }
    }

    public function test_a_match_carries_its_document_and_its_place_in_the_text(): void
    {
        $document = Document::factory()->indexed()->create(['title' => 'Contrat de maintenance']);
        $chunk = DocumentChunk::factory()->for($document)->create([
            'position' => 3,
            'content' => 'Intervention sous 48 heures.',
            'start_offset' => 120,
            'end_offset' => 148,
            'section' => 'ARTICLE 2',
            'embedding' => $this->axis(0),
        ]);

        [$match] = $this->search($document->user, $this->axis(0), 1);

        $this->assertSame($chunk->id, $match->chunkId);
        $this->assertSame($document->id, $match->documentId);
        $this->assertSame('Contrat de maintenance', $match->documentTitle);
        $this->assertSame(3, $match->position);
        $this->assertSame('Intervention sous 48 heures.', $match->content);
        $this->assertSame(120, $match->startOffset);
        $this->assertSame(148, $match->endOffset);
        $this->assertSame('ARTICLE 2', $match->section);
    }

    /**
     * @return array<string, array{array<string, string|null>, string, DocumentDateSource}>
     */
    public static function documentDates(): array
    {
        return [
            'saisie' => [['detected_date' => '2026-03-09', 'user_date' => '2025-12-01'], '2025-12-01', DocumentDateSource::User],
            'trouvée dans le texte' => [['detected_date' => '2026-03-09', 'user_date' => null], '2026-03-09', DocumentDateSource::Text],
            // 23 h 30 UTC le 24 = 25 décembre à Paris : le jour du dépôt est celui du fuseau d'affichage.
            'jour du dépôt à Paris' => [['detected_date' => null, 'user_date' => null], '2026-12-25', DocumentDateSource::Upload],
        ];
    }

    /**
     * @param  array<string, string|null>  $dates
     */
    #[DataProvider('documentDates')]
    public function test_a_match_carries_the_date_of_its_document(array $dates, string $date, DocumentDateSource $source): void
    {
        $document = Document::factory()->indexed()->create([...$dates, 'created_at' => '2026-12-24 23:30:00']);
        $this->chunk($document, $this->axis(0));

        [$match] = $this->search($document->user, $this->axis(0), 1);

        $this->assertSame($date, $match->documentDate?->date->toDateString());
        $this->assertSame($source, $match->documentDate->source);
    }

    public function test_another_users_chunks_are_never_returned_even_when_they_are_much_closer(): void
    {
        $mine = Document::factory()->indexed()->create();
        $mineChunk = $this->chunk($mine, $this->axis(1));
        $theirs = Document::factory()->indexed()->create();
        $this->chunk($theirs, $this->axis(0));
        $this->chunk($theirs, $this->axis(0), position: 1);

        $matches = $this->search($mine->user, $this->axis(0), 4);

        $this->assertSame([$mineChunk->id], $this->ids($matches));
    }

    public function test_a_user_with_fewer_chunks_than_requested_gets_all_of_them(): void
    {
        $document = Document::factory()->indexed()->create();
        $this->chunk($document, $this->axis(0));
        $this->chunk($document, $this->axis(1), position: 1);
        $this->chunk(Document::factory()->indexed()->create(), $this->axis(0));

        $this->assertCount(2, $this->search($document->user, $this->axis(0), 10));
    }

    public function test_only_the_requested_number_of_chunks_is_returned(): void
    {
        $document = Document::factory()->indexed()->create();

        foreach (range(0, 5) as $position) {
            $this->chunk($document, $this->axis($position), position: $position);
        }

        $this->assertCount(4, $this->search($document->user, $this->axis(0), 4));
    }

    public function test_a_document_never_indexed_is_left_out(): void
    {
        $user = User::factory()->create();
        $neverPublished = Document::factory()->for($user)->create(['indexing_status' => IndexingStatus::Processing]);
        $this->chunk($neverPublished, $this->axis(0));
        $indexed = Document::factory()->for($user)->indexed()->create();
        $kept = $this->chunk($indexed, $this->axis(1));

        $matches = $this->search($user, $this->axis(0), 4);

        $this->assertSame([$kept->id], $this->ids($matches));
    }

    public function test_chunks_of_another_embedding_model_are_left_out(): void
    {
        $document = Document::factory()->indexed()->create();
        DocumentChunk::factory()->for($document)->create(['embedding' => $this->axis(0), 'embedding_model' => 'ancien-modele', 'position' => 0]);
        $current = $this->chunk($document, $this->axis(1), position: 1);

        $matches = $this->search($document->user, $this->axis(0), 4);

        $this->assertSame([$current->id], $this->ids($matches));
    }

    /**
     * Pendant une réindexation, ou après son échec, les anciens morceaux restent publiés
     * (la publication est atomique) : le document doit rester trouvable.
     */
    #[DataProvider('reindexingStates')]
    public function test_a_document_being_reindexed_or_whose_reindexing_failed_keeps_its_old_chunks(IndexingStatus $status, ?IndexingFailure $failure): void
    {
        $document = Document::factory()->indexed()->create();
        $old = $this->chunk($document, $this->axis(0));
        $document->forceFill(['indexing_status' => $status, 'indexing_failure' => $failure])->save();

        $matches = $this->search($document->user, $this->axis(0), 4);

        $this->assertSame([$old->id], $this->ids($matches));
    }

    /**
     * @return array<string, array{IndexingStatus, ?IndexingFailure}>
     */
    public static function reindexingStates(): array
    {
        return [
            'réindexation en cours' => [IndexingStatus::Processing, null],
            'réindexation en échec' => [IndexingStatus::Failed, IndexingFailure::AiUnavailable],
        ];
    }

    public function test_a_user_without_any_indexed_document_gets_an_empty_list(): void
    {
        $this->chunk(Document::factory()->indexed()->create(), $this->axis(0));

        $this->assertSame([], $this->search(User::factory()->create(), $this->axis(0), 4));
    }

    public function test_the_query_binds_every_value_and_never_uses_the_vector_index(): void
    {
        $document = Document::factory()->indexed()->create();
        $this->chunk($document, $this->axis(0));
        $vector = $this->axis(2);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query;
        });

        $this->search($document->user, $vector, 4);

        $searches = array_values(array_filter($queries, fn (QueryExecuted $query): bool => str_contains($query->sql, 'VEC_DISTANCE_COSINE')));
        $this->assertCount(1, $searches);
        $search = $searches[0];
        $this->assertStringNotContainsString((string) config('ai.embeddings.model'), $search->sql);
        $this->assertCount(2, array_keys($search->bindings, $document->user_id, true));

        // Le vecteur est lu une fois, en valeur liée (jamais écrit dans le texte d'une requête).
        foreach ($queries as $query) {
            $this->assertStringNotContainsString(json_encode($vector), $query->sql);
        }
        $this->assertNotEmpty(array_filter($queries, fn (QueryExecuted $query): bool => in_array(json_encode($vector), $query->bindings, true)));

        // Recherche exacte : l'index vectoriel, commun à tous les comptes, n'est pas utilisé (docs/ai.md).
        DB::statement('SET '.VectorSearch::QUERY_VARIABLE.' = VEC_FromText(?)', [json_encode($vector)]);
        $plan = DB::select('EXPLAIN '.$search->sql, $search->bindings);
        $this->assertNotContains('document_chunks_embedding_vectorindex', array_column($plan, 'key'));
    }

    /**
     * MariaDB relirait VEC_FromText(?) pour chaque ligne : la question est lue une fois dans une
     * variable de session, puis effacée pour ne pas rester sur la connexion (worker, requêtes suivantes).
     */
    public function test_the_question_vector_does_not_stay_on_the_connection(): void
    {
        $document = Document::factory()->indexed()->create();
        $this->chunk($document, $this->axis(0));

        $this->search($document->user, $this->axis(0), 4);

        $this->assertNull(DB::selectOne('SELECT '.VectorSearch::QUERY_VARIABLE.' AS v')->v);
    }

    /**
     * Cas mesuré par le banc (scripts/vector-bench) : pour un compte qui a beaucoup de morceaux,
     * MariaDB choisit de lui-même l'index vectoriel commun, puis filtre par utilisateur, et perd
     * des voisins. La recherche doit rester exacte : les mêmes morceaux qu'un calcul complet.
     */
    public function test_a_large_account_gets_the_exact_nearest_chunks(): void
    {
        mt_srand(19);
        $large = Document::factory()->indexed()->create();
        $this->insertRandomChunks($large, 300);

        foreach (range(1, 4) as $other) {
            $this->insertRandomChunks(Document::factory()->indexed()->create(), 150);
        }

        DB::statement('ANALYZE TABLE document_chunks');
        $question = $this->randomVector();

        $found = $this->ids($this->search($large->user, $question, 10));

        $expected = DB::table('document_chunks')->where('user_id', $large->user_id)->get(['id', DB::raw('VEC_ToText(embedding) AS embedding_text')])
            ->map(fn (object $row): array => [(int) $row->id, $this->cosineDistance($question, json_decode($row->embedding_text, true))])
            ->sortBy([[1, 'asc'], [0, 'asc']])->take(10)->pluck(0)->all();
        $this->assertSame($expected, $found);
    }

    /**
     * @param  list<mixed>  $vector
     */
    #[DataProvider('invalidVectors')]
    public function test_an_invalid_question_vector_is_refused(array $vector): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->search(User::factory()->create(), $vector, 4);
    }

    /**
     * @return array<string, array{list<mixed>}>
     */
    public static function invalidVectors(): array
    {
        $dimensions = 768;

        return [
            'trop court' => [array_fill(0, $dimensions - 1, 0.1)],
            'trop long' => [array_fill(0, $dimensions + 1, 0.1)],
            'valeur non finie' => [array_merge(array_fill(0, $dimensions - 1, 0.1), [NAN])],
            'valeur infinie' => [array_merge(array_fill(0, $dimensions - 1, 0.1), [INF])],
            'texte' => [array_merge(array_fill(0, $dimensions - 1, 0.1), ['0.1'])],
            'clés non consécutives' => [array_combine(range(1, $dimensions), array_fill(0, $dimensions, 0.1))],
            'vecteur nul (aucune direction)' => [array_fill(0, $dimensions, 0.0)],
        ];
    }

    public function test_a_number_of_results_below_one_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->search(User::factory()->create(), $this->axis(0), 0);
    }

    public function test_the_number_of_results_is_capped(): void
    {
        $document = Document::factory()->indexed()->create();

        foreach (range(0, VectorSearch::MAX_RESULTS + 4) as $position) {
            $this->chunk($document, $this->axis($position), position: $position);
        }

        $this->assertCount(VectorSearch::MAX_RESULTS, $this->search($document->user, $this->axis(0), 1000));
    }

    /**
     * @param  array<mixed>  $vector
     * @return list<ChunkMatch>
     */
    private function search(User $user, array $vector, int $limit): array
    {
        return app(VectorSearch::class)->search($user, $vector, $limit);
    }

    /**
     * @param  list<ChunkMatch>  $matches
     * @return list<int>
     */
    private function ids(array $matches): array
    {
        return array_map(fn (ChunkMatch $match): int => $match->chunkId, $matches);
    }

    /**
     * @param  list<float>  $embedding
     */
    private function chunk(Document $document, array $embedding, int $position = 0): DocumentChunk
    {
        return DocumentChunk::factory()->for($document)->create(['embedding' => $embedding, 'position' => $position]);
    }

    private function insertRandomChunks(Document $document, int $count): void
    {
        foreach (array_chunk(range(0, $count - 1), 100) as $positions) {
            DB::insert(
                'INSERT INTO document_chunks (document_id, user_id, position, content, start_offset, end_offset, embedding_model, embedding) VALUES '
                .implode(',', array_fill(0, count($positions), '(?, ?, ?, ?, 0, 0, ?, VEC_FromText(?))')),
                array_merge(...array_map(fn (int $position): array => [
                    $document->id, $document->user_id, $position, 'Morceau '.$position, config('ai.embeddings.model'), json_encode($this->randomVector()),
                ], $positions)),
            );
        }
    }

    /**
     * @return list<float>
     */
    private function randomVector(): array
    {
        return array_map(fn (): float => mt_rand(-1000, 1000) / 1000, range(1, $this->dimensions));
    }

    /**
     * @param  list<float>  $first
     * @param  list<float>  $second
     */
    private function cosineDistance(array $first, array $second): float
    {
        $dot = 0.0;
        $firstNorm = 0.0;
        $secondNorm = 0.0;

        foreach ($first as $index => $value) {
            $dot += $value * $second[$index];
            $firstNorm += $value * $value;
            $secondNorm += $second[$index] * $second[$index];
        }

        return 1 - $dot / (sqrt($firstNorm) * sqrt($secondNorm));
    }

    /**
     * Vecteur unitaire sur un seul axe.
     *
     * @return list<float>
     */
    private function axis(int $axis): array
    {
        $vector = array_fill(0, $this->dimensions, 0.0);
        $vector[$axis] = 1.0;

        return $vector;
    }

    /**
     * Vecteur à 45° de deux axes.
     *
     * @return list<float>
     */
    private function mix(int $first, int $second): array
    {
        $vector = array_fill(0, $this->dimensions, 0.0);
        $vector[$first] = M_SQRT1_2;
        $vector[$second] = M_SQRT1_2;

        return $vector;
    }
}
