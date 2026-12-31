<?php

declare(strict_types=1);

namespace Tests\Unit\RagEval;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Scripts\RagEval\RetrievalMetrics;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class RetrievalMetricsTest extends TestCase
{
    public function test_it_counts_questions_with_at_least_one_and_with_every_passage_within_the_depth(): void
    {
        $summary = RetrievalMetrics::recall(['S' => [2], 'M' => [3, 6], 'Y' => [null], 'T' => [5]], 4);

        $this->assertSame(['questions' => 4, 'hits' => 2, 'complete' => 1, 'coverage' => 0.375], $summary);
    }

    public function test_the_reciprocal_rank_uses_the_first_relevant_passage(): void
    {
        $this->assertEqualsWithDelta((1 / 2 + 1 / 3 + 0.0) / 3, RetrievalMetrics::meanReciprocalRank(['S' => [2], 'M' => [null, 3], 'Y' => [null]]), 1e-9);
    }

    public function test_the_reciprocal_rank_of_an_empty_set_is_zero(): void
    {
        $this->assertSame(0.0, RetrievalMetrics::meanReciprocalRank([]));
    }

    public function test_questions_are_compared_pairwise_on_the_share_of_passages_they_receive(): void
    {
        $baseline = ['gain' => [5], 'same' => [2, null], 'loss' => [1, 4], 'moved' => [1]];
        $candidate = ['gain' => [5], 'same' => [1, null], 'loss' => [1, 6], 'moved' => [3]];

        $changes = RetrievalMetrics::compare($baseline, 4, $candidate, 5);

        $this->assertSame(['improved' => ['gain'], 'unchanged' => ['same', 'moved'], 'degraded' => ['loss']], $changes);
    }

    public function test_a_question_missing_from_the_candidate_measure_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RetrievalMetrics::compare(['S01' => [1]], 4, [], 4);
    }

    public function test_the_best_rank_among_several_lists_gives_the_candidate_pool(): void
    {
        $this->assertSame([3, null], RetrievalMetrics::bestRanks([[12, null], [3, null], [null, null]]));
    }

    public function test_percentiles_use_the_nearest_rank(): void
    {
        $values = range(1, 100);
        shuffle($values);

        $this->assertSame(50.0, RetrievalMetrics::percentile($values, 50));
        $this->assertSame(95.0, RetrievalMetrics::percentile($values, 95));
        $this->assertSame(7.0, RetrievalMetrics::percentile([7], 95));
    }

    public function test_the_percentile_of_nothing_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        RetrievalMetrics::percentile([], 50);
    }
}
