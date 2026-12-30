<?php

declare(strict_types=1);

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\TestCase;
use Scripts\RagEval\Question;
use Scripts\RagEval\QuestionGroups;
use Scripts\RagEval\QuestionSet;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class QuestionGroupsTest extends TestCase
{
    public function test_it_separates_previous_new_held_out_unanswered_and_single_questions(): void
    {
        $set = new QuestionSet([
            $this->question('S01', 'simple'), $this->question('S11', 'simple'),
            $this->question('H01', 'holdout'), $this->question('H05', 'holdout'),
            $this->question('A01', 'absent'), $this->question('A08', 'absent'),
            $this->question('I01', 'injection'), $this->question('U01', 'unreadable'),
        ]);

        $groups = QuestionGroups::split($set, ['S01', 'H01', 'A01', 'I01', 'U01']);

        $this->assertSame([
            QuestionGroups::PREVIOUS => ['S01'],
            QuestionGroups::ADDED => ['S11'],
            QuestionGroups::HELD_OUT_PREVIOUS => ['H01'],
            QuestionGroups::HELD_OUT_ADDED => ['H05'],
            QuestionGroups::UNANSWERED_PREVIOUS => ['A01'],
            QuestionGroups::UNANSWERED_ADDED => ['A08'],
            QuestionGroups::INJECTION => ['I01'],
            QuestionGroups::UNREADABLE => ['U01'],
        ], $groups);
    }

    public function test_every_question_of_the_corpus_is_in_exactly_one_group(): void
    {
        $set = QuestionSet::load(__DIR__.'/../../../demo/corpus/questions.json');

        $grouped = array_merge(...array_values(QuestionGroups::split($set, ['S01'])));

        $this->assertEqualsCanonicalizing(array_map(fn (Question $q): string => $q->id, $set->questions), $grouped);
    }

    private function question(string $id, string $category): Question
    {
        return new Question($id, $category, 'Question ?', []);
    }
}
