<?php

declare(strict_types=1);

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\TestCase;
use Scripts\RagEval\DemoCandidates;
use Scripts\RagEval\Trial;
use Scripts\RagEval\TrialResult;
use Scripts\RagEval\Verdict;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class DemoCandidatesTest extends TestCase
{
    public function test_a_question_clean_on_every_trial_is_listed_with_its_times(): void
    {
        $candidates = DemoCandidates::of(
            [$this->judged('S01', 1, total: 20000), $this->judged('S01', 2, total: 4000)],
            [$this->trial('S01', 1, 'Trente jours.'), $this->trial('S01', 2, 'Trente jours.')],
            2,
        );

        $this->assertSame(['S01' => ['trials' => 2, 'meanTotalMs' => 12000, 'firstPassTotalMs' => 20000]], $candidates);
    }

    public function test_one_failed_trial_removes_the_question(): void
    {
        $candidates = DemoCandidates::of(
            [$this->judged('S01', 1), $this->judged('S01', 2, correct: false), $this->judged('M01', 1, source: false), $this->judged('T01', 1, invented: true)],
            [],
            1,
        );

        $this->assertSame([], $candidates);
    }

    public function test_a_trailing_refusal_removes_the_question(): void
    {
        $candidates = DemoCandidates::of(
            [$this->judged('S01', 1)],
            [$this->trial('S01', 1, 'Trente jours. Je ne trouve pas d’information sur le reste.')],
            1,
        );

        $this->assertSame([], $candidates);
    }

    public function test_a_question_without_an_expected_source_can_be_listed(): void
    {
        $candidates = DemoCandidates::of([$this->judged('A01', 1, source: null, total: 1500)], [], 1);

        $this->assertArrayHasKey('A01', $candidates);
    }

    public function test_a_question_tried_less_often_than_planned_is_not_listed(): void
    {
        $candidates = DemoCandidates::of([$this->judged('S01', 1)], [], 5);

        $this->assertSame([], $candidates);
    }

    private function judged(string $id, int $run, bool $correct = true, ?bool $source = true, bool $invented = false, int $total = 1000): TrialResult
    {
        return new TrialResult($id, $run, Verdict::cases()[0], $correct, $source, $source, $invented, null, [], [], null, $total);
    }

    private function trial(string $id, int $run, string $answer): Trial
    {
        return new Trial($id, $run, $answer, 'answered', [], [], 0, null, 1000);
    }
}
