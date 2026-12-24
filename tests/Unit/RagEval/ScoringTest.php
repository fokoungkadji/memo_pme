<?php

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\TestCase;
use Scripts\RagEval\Question;
use Scripts\RagEval\Scoring;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class ScoringTest extends TestCase
{
    public function test_it_finds_the_rank_of_each_expected_passage(): void
    {
        $expected = [
            ['document' => 'a.txt', 'anchor' => 'trois mois'],
            ['document' => 'b.txt', 'anchor' => 'six mois'],
        ];
        $results = [
            ['document' => 'c.txt', 'content' => 'rien', 'distance' => 0.1],
            ['document' => 'b.txt', 'content' => 'un préavis de   six\nmois', 'distance' => 0.2],
            ['document' => 'a.txt', 'content' => 'un préavis de trois mois', 'distance' => 0.3],
        ];

        $this->assertSame([3, null], Scoring::ranks($expected, $results));
    }

    public function test_the_anchor_must_be_in_the_chunk_of_the_right_document(): void
    {
        $expected = ['document' => 'a.txt', 'anchor' => 'trois mois'];

        $this->assertFalse(Question::chunkMatches($expected, 'autre.txt', 'trois mois'));
        $this->assertFalse(Question::chunkMatches($expected, 'a.txt', 'trois'));
        $this->assertTrue(Question::chunkMatches($expected, 'a.txt', "préavis de trois\n mois"));
    }

    public function test_it_summarizes_hit_completeness_and_reciprocal_rank(): void
    {
        $summary = Scoring::summarize([2, 6, null], 4);

        $this->assertTrue($summary['hit']);
        $this->assertFalse($summary['complete']);
        $this->assertEqualsWithDelta(1 / 3, $summary['coverage'], 1e-9);
        $this->assertSame(2, $summary['firstRank']);
        $this->assertEqualsWithDelta(0.5, $summary['reciprocalRank'], 1e-9);
    }

    public function test_a_passage_found_below_k_is_not_a_hit_but_still_counts_for_mrr(): void
    {
        $summary = Scoring::summarize([5], 4);

        $this->assertFalse($summary['hit']);
        $this->assertEqualsWithDelta(0.2, $summary['reciprocalRank'], 1e-9);
    }

    public function test_a_question_without_passage_has_no_hit(): void
    {
        $summary = Scoring::summarize([], 4);

        $this->assertFalse($summary['hit']);
        $this->assertFalse($summary['complete']);
        $this->assertNull($summary['firstRank']);
    }

    public function test_it_finds_a_threshold_that_separates_answerable_from_absent_questions(): void
    {
        $threshold = Scoring::bestThreshold([0.20, 0.25, 0.30], [0.40, 0.45]);

        $this->assertTrue($threshold['separable']);
        $this->assertSame(0.30, $threshold['threshold']);
        $this->assertSame(1.0, $threshold['balanced']);
    }

    public function test_it_reports_when_no_threshold_separates_the_questions(): void
    {
        $threshold = Scoring::bestThreshold([0.20, 0.45], [0.30, 0.50]);

        $this->assertFalse($threshold['separable']);
        $this->assertLessThan(1.0, $threshold['balanced']);
    }

    public function test_cosine_distance_of_identical_and_orthogonal_vectors(): void
    {
        $this->assertEqualsWithDelta(0.0, Scoring::cosineDistance([1.0, 2.0], [2.0, 4.0]), 1e-9);
        $this->assertEqualsWithDelta(1.0, Scoring::cosineDistance([1.0, 0.0], [0.0, 3.0]), 1e-9);
        $this->assertSame(1.0, Scoring::cosineDistance([0.0, 0.0], [1.0, 1.0]));
    }
}
