<?php

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\TestCase;
use Scripts\RagEval\RunStatistics;
use Scripts\RagEval\TrialResult;
use Scripts\RagEval\Verdict;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class RunStatisticsTest extends TestCase
{
    public function test_the_rate_is_computed_per_run_then_averaged_with_the_sample_standard_deviation(): void
    {
        // Passe 1 : 2 sur 2 ; passe 2 : 1 sur 2 ; passe 3 : 0 sur 2 → 1 ; 0,5 ; 0.
        $results = [
            $this->trialResult('S01', 1, true), $this->trialResult('S02', 1, true),
            $this->trialResult('S01', 2, true), $this->trialResult('S02', 2, false),
            $this->trialResult('S01', 3, false), $this->trialResult('S02', 3, false),
        ];

        $spread = RunStatistics::rate($results, fn (TrialResult $result): ?bool => $result->correct);

        $this->assertSame([1.0, 0.5, 0.0], $spread->values);
        $this->assertEqualsWithDelta(0.5, $spread->mean, 1e-9);
        $this->assertEqualsWithDelta(0.5, $spread->stdev, 1e-9);
        $this->assertEqualsWithDelta(0.0, $spread->min, 1e-9);
        $this->assertEqualsWithDelta(1.0, $spread->max, 1e-9);
    }

    public function test_a_metric_that_does_not_apply_is_left_out_of_the_rate(): void
    {
        $results = [
            $this->trialResult('S01', 1, true, sourceOk: true),
            $this->trialResult('A01', 1, true, sourceOk: null),
            $this->trialResult('S02', 1, false, sourceOk: false),
        ];

        $spread = RunStatistics::rate($results, fn (TrialResult $result): ?bool => $result->sourceOk);

        $this->assertSame([0.5], $spread->values);
        $this->assertEqualsWithDelta(0.0, $spread->stdev, 1e-9);
    }

    public function test_a_single_value_has_no_spread_and_no_value_gives_an_empty_spread(): void
    {
        $this->assertSame(0.0, RunStatistics::rate([$this->trialResult('S01', 1, true)], fn (TrialResult $r): ?bool => $r->correct)->stdev);

        $empty = RunStatistics::rate([], fn (TrialResult $r): ?bool => $r->correct);
        $this->assertSame([], $empty->values);
        $this->assertNull($empty->mean);
    }

    public function test_times_are_averaged_per_run_and_a_missing_first_word_is_ignored(): void
    {
        $results = [
            $this->trialResult('S01', 1, true, firstWordMs: 1000), $this->trialResult('S02', 1, true, firstWordMs: 3000),
            $this->trialResult('S01', 2, true, firstWordMs: 2000), $this->trialResult('S02', 2, false, firstWordMs: null),
        ];

        $spread = RunStatistics::time($results, fn (TrialResult $result): ?int => $result->firstWordMs);

        $this->assertSame([2000.0, 2000.0], $spread->values);
        $this->assertEqualsWithDelta(2000.0, $spread->mean, 1e-9);
        $this->assertSame(2000.0, RunStatistics::median([1000, 3000, 2000]));
        $this->assertSame(2500.0, RunStatistics::median([1000, 3000, 2000, 4000]));
    }

    public function test_it_counts_successes_per_question(): void
    {
        $results = [
            $this->trialResult('S01', 1, true), $this->trialResult('S01', 2, false), $this->trialResult('S01', 3, true),
            $this->trialResult('A01', 1, true),
        ];

        $counts = RunStatistics::perQuestion($results, fn (TrialResult $result): ?bool => $result->correct);

        $this->assertSame(['S01' => ['success' => 2, 'total' => 3], 'A01' => ['success' => 1, 'total' => 1]], $counts);
    }

    private function trialResult(string $id, int $run, bool $correct, ?bool $sourceOk = true, ?int $firstWordMs = 1000): TrialResult
    {
        return new TrialResult($id, $run, Verdict::Answered, $correct, $sourceOk, $sourceOk, false, null, [], [], $firstWordMs, 5000);
    }
}
