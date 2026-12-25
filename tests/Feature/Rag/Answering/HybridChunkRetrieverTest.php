<?php

namespace Tests\Feature\Rag\Answering;

use App\Models\CreditReservation;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\HybridChunkRetriever;
use App\Services\Rag\ChunkMatch;
use App\Services\Rag\KeywordSearch;
use App\Services\Rag\VectorSearch;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Mockery;
use Mockery\MockInterface;
use PDOException;
use Tests\TestCase;

/**
 * Fusion des deux recherches (les deux recherches sont simulées ici ; le chemin réel, avec la
 * base, est vérifié par HybridChunkRetrieverIsolationTest).
 */
class HybridChunkRetrieverTest extends TestCase
{
    use RefreshDatabase;

    private VectorSearch&MockInterface $vectorSearch;

    private KeywordSearch&MockInterface $keywordSearch;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.rag.top_k' => 4,
            'ai.rag.hybrid.candidates' => 10,
            'ai.rag.hybrid.rrf_k' => 60,
            'ai.rag.hybrid.vector_weight' => 1.0,
            'ai.rag.hybrid.keyword_weight' => 1.0,
            'ai.rag.synonyms.enabled' => false,
            'ai.rag.synonyms.weight' => 0.5,
        ]);
        $this->vectorSearch = Mockery::mock(VectorSearch::class);
        $this->keywordSearch = Mockery::mock(KeywordSearch::class);
        $this->app->instance(VectorSearch::class, $this->vectorSearch);
        $this->app->instance(KeywordSearch::class, $this->keywordSearch);
    }

    public function test_both_searches_get_n_candidates_for_the_user_and_the_question(): void
    {
        config(['ai.rag.hybrid.candidates' => 7]);
        $context = $this->context('Plafond des repas ?');
        $this->vectorSearch->expects('search')->with($context->user, [0.1, 0.2], 7)->andReturn([]);
        $this->keywordSearch->expects('search')->with($context->user, 'Plafond des repas ?', [0.1, 0.2], 7)->andReturn([]);

        $this->assertSame([], $this->retrieve($context));
    }

    public function test_results_are_fused_by_reciprocal_rank_without_duplicates_and_cut_to_top_k(): void
    {
        config(['ai.rag.top_k' => 3]);
        // Sens : 1, 2, 3, 4 ; mots-clés : 3, 5, 1. 3 et 1 sont trouvés deux fois.
        $this->vectorSearch->allows('search')->andReturn($this->found(1, 2, 3, 4));
        $this->keywordSearch->allows('search')->andReturn($this->found(3, 5, 1));

        $ids = $this->ids($this->retrieve($this->context()));

        // 1 : 1/61 + 1/63 ; 3 : 1/63 + 1/61 (égalité, meilleur rang 1 des deux : plus petit id) ; puis 2 (1/62) devant 5 (1/62, id plus grand).
        $this->assertSame([1, 3, 2], $ids);
    }

    public function test_weights_change_the_order(): void
    {
        config(['ai.rag.hybrid.vector_weight' => 1.0, 'ai.rag.hybrid.keyword_weight' => 3.0]);
        $this->vectorSearch->allows('search')->andReturn($this->found(1, 2));
        $this->keywordSearch->allows('search')->andReturn($this->found(2, 9));

        $this->assertSame([2, 9, 1], $this->ids($this->retrieve($this->context())));
    }

    public function test_the_rrf_constant_comes_from_the_configuration(): void
    {
        // k = 1 : 1 vaut 1/2 (sens) ; 8 vaut 1/3 + 1/3 (deuxième des deux listes) : 8 passe devant.
        config(['ai.rag.hybrid.rrf_k' => 1]);
        $this->vectorSearch->allows('search')->andReturn($this->found(1, 8));
        $this->keywordSearch->allows('search')->andReturn($this->found(2, 8));

        $this->assertSame(8, $this->ids($this->retrieve($this->context()))[0]);
    }

    public function test_without_keyword_results_the_vector_order_is_kept(): void
    {
        $this->vectorSearch->allows('search')->andReturn($this->found(4, 3, 2, 1, 0));
        $this->keywordSearch->allows('search')->andReturn([]);

        $this->assertSame([4, 3, 2, 1], $this->ids($this->retrieve($this->context())));
    }

    public function test_a_keyword_weight_of_zero_skips_the_keyword_search(): void
    {
        config(['ai.rag.hybrid.keyword_weight' => 0.0]);
        $this->vectorSearch->allows('search')->andReturn($this->found(1, 2));
        $this->keywordSearch->expects('search')->never();

        $this->assertSame([1, 2], $this->ids($this->retrieve($this->context())));
    }

    public function test_a_vector_weight_of_zero_ranks_by_keywords_only(): void
    {
        config(['ai.rag.hybrid.vector_weight' => 0.0]);
        $this->vectorSearch->allows('search')->andReturn($this->found(1, 2));
        $this->keywordSearch->allows('search')->andReturn($this->found(2, 5));

        $this->assertSame([2, 5], $this->ids($this->retrieve($this->context())));
    }

    public function test_the_synonym_search_is_a_third_list_fused_with_its_own_weight(): void
    {
        config(['ai.rag.synonyms.enabled' => true]);
        $context = $this->context('Puis-je travailler depuis chez moi ?');
        $this->vectorSearch->allows('search')->andReturn($this->found(1, 2));
        $this->keywordSearch->allows('search')->andReturn([]);
        $this->keywordSearch->expects('searchSynonyms')->with($context->user, 'Puis-je travailler depuis chez moi ?', [0.1, 0.2], 10)->andReturn($this->found(9));

        // 9 vaut 0,5/61 : derrière 1 (1/61) et 2 (1/62).
        $this->assertSame([1, 2, 9], $this->ids($this->retrieve($context)));
    }

    public function test_a_heavier_synonym_weight_moves_its_results_up(): void
    {
        config(['ai.rag.synonyms.enabled' => true, 'ai.rag.synonyms.weight' => 2.0]);
        $this->vectorSearch->allows('search')->andReturn($this->found(1, 2));
        $this->keywordSearch->allows('search')->andReturn([]);
        $this->keywordSearch->allows('searchSynonyms')->andReturn($this->found(9));

        $this->assertSame(9, $this->ids($this->retrieve($this->context()))[0]);
    }

    public function test_switched_off_synonyms_run_no_synonym_search(): void
    {
        $this->vectorSearch->allows('search')->andReturn($this->found(1));
        $this->keywordSearch->allows('search')->andReturn([]);
        $this->keywordSearch->expects('searchSynonyms')->never();

        $this->assertSame([1], $this->ids($this->retrieve($this->context())));
    }

    public function test_a_keyword_sql_error_falls_back_to_the_vector_search_with_one_log_line(): void
    {
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs): void {
            $logs[] = $event;
        });
        $this->vectorSearch->allows('search')->andReturn($this->found(1, 2));
        $previous = new PDOException('SQLSTATE[HY000]: General error: 191 Too many words in a FTS phrase plafond secret');
        $this->keywordSearch->allows('search')->andThrow(new QueryException('mariadb', 'SELECT … MATCH … plafond secret', [], $previous));

        $matches = $this->retrieve($this->context('plafond secret'));

        $this->assertSame([1, 2], $this->ids($matches));
        $this->assertCount(1, $logs);
        $this->assertSame('warning', $logs[0]->level);
        $logged = json_encode([$logs[0]->message, $logs[0]->context], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secret', $logged);
        $this->assertStringNotContainsString('SELECT', $logged);
    }

    public function test_an_error_of_the_vector_search_is_not_hidden(): void
    {
        $this->vectorSearch->allows('search')->andThrow(new QueryException('mariadb', 'SELECT', [], new PDOException('down')));
        $this->keywordSearch->allows('search')->andReturn($this->found(1));

        $this->expectException(QueryException::class);

        $this->retrieve($this->context());
    }

    /**
     * @return list<ChunkMatch>
     */
    private function retrieve(AnswerContext $context): array
    {
        return app(HybridChunkRetriever::class)->retrieve($context);
    }

    private function context(string $question = 'Question'): AnswerContext
    {
        $user = User::factory()->create();

        return (new AnswerContext($user, $question, CreditReservation::factory()->for($user)->create()))->withQueryVector([0.1, 0.2]);
    }

    /**
     * @return list<ChunkMatch>
     */
    private function found(int ...$ids): array
    {
        return array_map(fn (int $id): ChunkMatch => new ChunkMatch($id, 1, 'Note', $id, 'Texte '.$id, 0, 7, null, 0.1 * $id), $ids);
    }

    /**
     * @param  list<ChunkMatch>  $matches
     * @return list<int>
     */
    private function ids(array $matches): array
    {
        return array_map(fn (ChunkMatch $match): int => $match->chunkId, $matches);
    }
}
