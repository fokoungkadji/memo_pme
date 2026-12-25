<?php

namespace Tests\Feature\Rag;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use App\Services\Rag\ChunkMatch;
use App\Services\Rag\KeywordSearch;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

/**
 * Recherche FULLTEXT dans les morceaux d'un utilisateur. InnoDB ne voit dans un index FULLTEXT
 * que les lignes validées (même dans la transaction qui les écrit) : ces tests valident leurs
 * données pour de vrai (DatabaseTruncation) au lieu de les annuler (RefreshDatabase).
 */
class KeywordSearchTest extends TestCase
{
    use DatabaseTruncation, TruncatesTablesAfterEach;

    private int $dimensions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dimensions = (int) config('ai.embeddings.dim');
    }

    public function test_chunks_containing_the_keywords_come_back_best_first(): void
    {
        $document = Document::factory()->indexed()->create();
        $this->chunk($document, 'La cantine ferme à 14 heures.', 0);
        $once = $this->chunk($document, 'Le plafond des repas est fixé par la direction.', 1);
        $twice = $this->chunk($document, 'Plafond des repas : 25 euros. Au-delà du plafond, rien.', 2);

        $matches = $this->search($document->user, 'Quel est le plafond des repas ?');

        $this->assertSame([$twice->id, $once->id], $this->ids($matches));
    }

    public function test_the_synonym_search_finds_the_chunk_that_uses_the_equivalent_word(): void
    {
        $document = Document::factory()->indexed()->create();
        $chunk = $this->chunk($document, 'Le télétravail est possible deux jours par semaine.', 0);
        $this->chunk($document, 'La cantine ferme à 14 heures.', 1);

        $matches = app(KeywordSearch::class)->searchSynonyms($document->user, 'Puis-je travailler depuis chez moi ?', $this->axis(0), 10);

        $this->assertSame([$chunk->id], $this->ids($matches));
        $this->assertSame([], $this->search($document->user, 'Puis-je travailler depuis chez moi ?'));
    }

    public function test_the_synonym_search_runs_no_query_without_a_known_term(): void
    {
        $user = Document::factory()->indexed()->create()->user;
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->assertSame([], app(KeywordSearch::class)->searchSynonyms($user, 'Quelle est la capitale de l’Australie ?', $this->axis(0), 10));
        $this->assertSame(0, $queries);
    }

    public function test_another_users_chunks_are_never_returned_even_with_the_same_text(): void
    {
        $mine = Document::factory()->indexed()->create();
        $theirs = Document::factory()->indexed()->create();
        $this->chunk($theirs, 'Plafond des repas : 25 euros.', 0);
        $this->chunk($theirs, 'Plafond des repas : 28 euros.', 1);
        $own = $this->chunk($mine, 'Plafond des repas : 25 euros.', 0);

        $this->assertSame([$own->id], $this->ids($this->search($mine->user, 'plafond repas')));
        $this->assertCount(2, $this->search($theirs->user, 'plafond repas'));
    }

    public function test_a_document_never_indexed_is_left_out(): void
    {
        $document = Document::factory()->create(['indexed_at' => null]);
        $this->chunk($document, 'Plafond des repas : 25 euros.', 0);

        $this->assertSame([], $this->search($document->user, 'plafond repas'));
    }

    public function test_chunks_of_another_embedding_model_are_left_out(): void
    {
        $document = Document::factory()->indexed()->create();
        DocumentChunk::factory()->for($document)->create(['content' => 'Plafond des repas.', 'embedding_model' => 'ancien-modele', 'embedding' => $this->axis(0)]);
        $current = $this->chunk($document, 'Plafond des repas, version courante.', 1);

        $this->assertSame([$current->id], $this->ids($this->search($document->user, 'plafond repas')));
    }

    public function test_accents_and_case_are_ignored(): void
    {
        $document = Document::factory()->indexed()->create();
        $chunk = $this->chunk($document, 'Le TÉLÉTRAVAIL est possible deux jours par semaine.', 0);

        $this->assertSame([$chunk->id], $this->ids($this->search($document->user, 'teletravail')));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function booleanOperators(): array
    {
        return [
            'exclusion' => ['plafond -repas'],
            'obligation' => ['+plafond +inexistant'],
            'troncature' => ['plaf*'],
            'phrase' => ['"repas plafond"'],
            'groupes et poids' => ['(plafond) <repas >frais ~note'],
            'distance' => ['"plafond repas" @2'],
            'apostrophe et guillemets' => ["l'indemnité \" ' ` \\"],
        ];
    }

    #[DataProvider('booleanOperators')]
    public function test_boolean_operators_in_the_question_are_plain_text(string $question): void
    {
        $document = Document::factory()->indexed()->create();
        $chunk = $this->chunk($document, 'Plafond des repas et indemnité de frais.', 0);
        $this->chunk($document, 'Rien à voir.', 1);

        $matches = $this->search($document->user, $question);

        // Sans interprétation : « -repas » ne retire pas le morceau, « +inexistant » ne l'exige pas,
        // « plaf* » ne tronque rien (aucun mot « plaf »), et aucune erreur SQL.
        $expected = $question === 'plaf*' ? [] : [$chunk->id];
        $this->assertSame($expected, $this->ids($matches));
    }

    #[DataProvider('questionsWithoutKeywords')]
    public function test_a_question_without_any_usable_keyword_runs_no_query(string $question): void
    {
        $document = Document::factory()->indexed()->create();
        $this->chunk($document, 'Qui est le responsable ? Il est là.', 0);
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries += str_contains($query->sql, 'MATCH') ? 1 : 0;
        });

        $this->assertSame([], $this->search($document->user, $question));
        $this->assertSame(0, $queries);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function questionsWithoutKeywords(): array
    {
        return [
            'vide' => [''],
            'espaces' => ['   '],
            'mots courts' => ['Où va-t-on ?'],
            'mots vides' => ['Qui est-ce que vous êtes ?'],
            'ponctuation seule' => ['+-*"()<>~@ ?!'],
        ];
    }

    public function test_the_query_binds_every_value_and_filters_by_user(): void
    {
        $document = Document::factory()->indexed()->create();
        $this->chunk($document, 'Plafond des repas.', 0);
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query;
        });

        $this->search($document->user, "plafond'; DROP TABLE users; --");

        $searches = array_values(array_filter($queries, fn (QueryExecuted $query): bool => str_contains($query->sql, 'MATCH')));
        $this->assertCount(1, $searches);
        $this->assertStringNotContainsString('plafond', $searches[0]->sql);
        $this->assertStringNotContainsString((string) $document->user_id, $searches[0]->sql);
        $this->assertStringContainsString('c.user_id = ?', $searches[0]->sql);
        $this->assertStringContainsString('d.user_id = ?', $searches[0]->sql);
        $this->assertContains('plafond drop table users', $searches[0]->bindings);
    }

    public function test_a_match_carries_its_cosine_distance_to_the_question(): void
    {
        $document = Document::factory()->indexed()->create(['title' => 'Note de frais']);
        DocumentChunk::factory()->for($document)->create(['content' => 'Plafond des repas.', 'section' => 'Repas', 'embedding' => $this->axis(1)]);

        [$match] = $this->search($document->user, 'plafond', $this->axis(0));

        $this->assertSame('Note de frais', $match->documentTitle);
        $this->assertSame('Repas', $match->section);
        $this->assertEqualsWithDelta(1.0, $match->distance, 1e-6);
    }

    public function test_only_the_requested_number_of_chunks_is_returned(): void
    {
        $document = Document::factory()->indexed()->create();

        foreach (range(0, 5) as $position) {
            $this->chunk($document, 'Plafond numéro '.$position, $position);
        }

        $this->assertCount(3, $this->search($document->user, 'plafond', limit: 3));
    }

    public function test_the_question_vector_does_not_stay_on_the_connection(): void
    {
        $document = Document::factory()->indexed()->create();
        $this->chunk($document, 'Plafond des repas.', 0);

        $this->search($document->user, 'plafond');

        $this->assertNull(DB::selectOne('SELECT @memo_query_vector AS v')->v);
    }

    /**
     * @param  list<float>|null  $vector
     * @return list<ChunkMatch>
     */
    private function search(User $user, string $question, ?array $vector = null, int $limit = 10): array
    {
        return app(KeywordSearch::class)->search($user, $question, $vector ?? $this->axis(0), $limit);
    }

    /**
     * @param  list<ChunkMatch>  $matches
     * @return list<int>
     */
    private function ids(array $matches): array
    {
        return array_map(fn (ChunkMatch $match): int => $match->chunkId, $matches);
    }

    private function chunk(Document $document, string $content, int $position): DocumentChunk
    {
        return DocumentChunk::factory()->for($document)->create(['content' => $content, 'position' => $position, 'embedding' => $this->axis(0)]);
    }

    /**
     * @return list<float>
     */
    private function axis(int $axis): array
    {
        $vector = array_fill(0, $this->dimensions, 0.0);
        $vector[$axis] = 1.0;

        return $vector;
    }
}
