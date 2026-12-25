<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\ChunkMatch;
use App\Services\Rag\ReciprocalRankFusion;
use PHPUnit\Framework\TestCase;

/**
 * Fusion RRF : score = somme des poids / (k + rang) dans chaque liste, un morceau une seule fois.
 */
class ReciprocalRankFusionTest extends TestCase
{
    public function test_chunks_found_by_both_searches_come_first_in_the_expected_order(): void
    {
        $fused = (new ReciprocalRankFusion(k: 60))->fuse(
            [$this->ranking([1, 2, 3, 4]), $this->ranking([3, 5, 1])],
            weights: [1.0, 1.0],
            limit: 4,
        );

        // 1 : 1/61 + 1/63 ; 3 : 1/63 + 1/61 (égalité, meilleur rang 1 des deux) ; 2 : 1/62 ; 5 : 1/62.
        $this->assertSame([1, 3, 2, 5], $this->ids($fused));
    }

    public function test_a_chunk_is_returned_once_with_its_vector_distance(): void
    {
        $vector = $this->ranking([7, 8]);
        $keywords = [new ChunkMatch(7, 1, 'Doc', 0, 'Texte 7', 0, 7, null, 0.42)];

        $fused = (new ReciprocalRankFusion(k: 60))->fuse([$vector, $keywords], [1.0, 1.0], 10);

        $this->assertSame([7, 8], $this->ids($fused));
        $this->assertSame($vector[0]->distance, $fused[0]->distance);
    }

    public function test_the_weights_change_which_search_counts_more(): void
    {
        $vector = $this->ranking([1, 2]);
        $keywords = $this->ranking([2, 1]);

        $this->assertSame([1, 2], $this->ids((new ReciprocalRankFusion(k: 60))->fuse([$vector, $keywords], [2.0, 1.0], 2)));
        $this->assertSame([2, 1], $this->ids((new ReciprocalRankFusion(k: 60))->fuse([$vector, $keywords], [1.0, 2.0], 2)));
    }

    public function test_a_list_with_a_zero_weight_adds_nothing(): void
    {
        $fused = (new ReciprocalRankFusion(k: 60))->fuse([$this->ranking([1]), $this->ranking([9])], [1.0, 0.0], 5);

        $this->assertSame([1], $this->ids($fused));
    }

    public function test_equal_scores_are_ordered_by_best_rank_then_by_chunk_id(): void
    {
        $fused = (new ReciprocalRankFusion(k: 60))->fuse([$this->ranking([4]), $this->ranking([2])], [1.0, 1.0], 5);

        $this->assertSame([2, 4], $this->ids($fused));
    }

    public function test_empty_lists_give_an_empty_result_and_the_limit_is_kept(): void
    {
        $this->assertSame([], (new ReciprocalRankFusion(k: 60))->fuse([[], []], [1.0, 1.0], 4));
        $this->assertCount(2, (new ReciprocalRankFusion(k: 60))->fuse([$this->ranking([1, 2, 3])], [1.0], 2));
    }

    /**
     * @param  list<int>  $ids
     * @return list<ChunkMatch>
     */
    private function ranking(array $ids): array
    {
        return array_map(fn (int $id): ChunkMatch => new ChunkMatch($id, 1, 'Doc', $id, 'Texte '.$id, 0, 7, null, $id / 100), $ids);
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
