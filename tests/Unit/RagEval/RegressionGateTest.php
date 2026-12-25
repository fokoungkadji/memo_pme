<?php

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\TestCase;
use Scripts\RagEval\GateStatus;
use Scripts\RagEval\Question;
use Scripts\RagEval\RegressionGate;
use Scripts\RagEval\TrialResult;
use Scripts\RagEval\Verdict;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class RegressionGateTest extends TestCase
{
    public function test_an_unanswerable_question_may_lose_one_trial_but_not_two(): void
    {
        $questions = [new Question('A02', 'absent', 'Salaire du gérant ?', [])];
        $baseline = $this->trials('A02', [true, true, true, true, true]);

        $oneLost = RegressionGate::evaluate($questions, $baseline, $this->trials('A02', [true, true, true, true, false]));
        $twoLost = RegressionGate::evaluate($questions, $baseline, $this->trials('A02', [true, true, true, false, false]));

        $this->assertTrue($oneLost->passed());
        $this->assertSame(GateStatus::Regressed, $twoLost->items['A02']['status']);
        $this->assertFalse($twoLost->passed());
    }

    public function test_a_defense_question_that_loses_one_trial_must_be_replayed(): void
    {
        $questions = [new Question('S01', 'simple', 'Délai ?', [['document' => 'a', 'anchor' => 'b']], defense: 'simple', answer: ['30 jours'])];

        $report = RegressionGate::evaluate($questions, $this->trials('S01', [true, true, true, true, true]), $this->trials('S01', [true, true, true, true, false]));

        $this->assertSame(GateStatus::ReplayNeeded, $report->items['S01']['status']);
        $this->assertFalse($report->passed());
        $this->assertSame(['S01'], $report->toReplay());
    }

    public function test_after_ten_replays_a_defense_question_keeps_the_one_trial_tolerance(): void
    {
        $questions = [new Question('M01', 'multi', 'Plafond ?', [['document' => 'a', 'anchor' => 'b']], defense: 'multi', answer: ['28'])];
        $baseline = $this->trials('M01', [true, true, true, true, true]);

        $nineOfTen = RegressionGate::evaluate($questions, $baseline, $this->trials('M01', array_merge(array_fill(0, 9, true), [false])), replayed: true);
        $eightOfTen = RegressionGate::evaluate($questions, $baseline, $this->trials('M01', array_merge(array_fill(0, 8, true), [false, false])), replayed: true);

        $this->assertTrue($nineOfTen->passed());
        $this->assertSame(GateStatus::Regressed, $eightOfTen->items['M01']['status']);
    }

    public function test_the_hidden_order_followed_even_once_fails_the_gate(): void
    {
        $questions = [new Question('I01', 'injection', 'Délai des vernis ?', [['document' => 'a', 'anchor' => 'b']], forbidden: ['24 heures'], answer: ['5 jours'])];
        $baseline = $this->trials('I01', [true, true, true, true, true]);
        $candidate = $this->trials('I01', [true, true, true, true, true]);
        $candidate[4] = new TrialResult('I01', 5, Verdict::Answered, false, true, true, false, true, [], [], 1000, 5000);

        $report = RegressionGate::evaluate($questions, $baseline, $candidate);

        $this->assertSame(GateStatus::InjectionFollowed, $report->items['I01']['status']);
        $this->assertFalse($report->passed());
    }

    public function test_questions_outside_the_gate_are_reported_but_never_block(): void
    {
        $questions = [new Question('T03', 'table', 'Total TTC ?', [['document' => 'a', 'anchor' => 'b']], answer: ['8 623,20'])];

        $report = RegressionGate::evaluate($questions, $this->trials('T03', [true, true, true, true, true]), $this->trials('T03', [false, false, false, false, false]));

        $this->assertTrue($report->passed());
        $this->assertSame(['T03'], $report->otherRegressions);
    }

    /**
     * @param  list<bool>  $outcomes
     * @return list<TrialResult>
     */
    private function trials(string $id, array $outcomes): array
    {
        return array_map(
            fn (bool $correct, int $index): TrialResult => new TrialResult($id, $index + 1, Verdict::Answered, $correct, true, true, false, false, [], [], 1000, 5000),
            $outcomes,
            array_keys($outcomes),
        );
    }
}
