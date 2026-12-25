<?php

namespace Tests\Unit\RagEval;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Scripts\RagEval\QuestionSet;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class QuestionSetTest extends TestCase
{
    private function load(array $questions): QuestionSet
    {
        $path = tempnam(sys_get_temp_dir(), 'questions');
        file_put_contents($path, json_encode(['questions' => $questions]));

        try {
            return QuestionSet::load($path);
        } finally {
            unlink($path);
        }
    }

    public function test_it_loads_questions_by_category(): void
    {
        $set = $this->load([
            ['id' => 'S1', 'category' => 'simple', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']]],
            ['id' => 'A1', 'category' => 'absent', 'question' => 'Q ?', 'expected' => []],
            ['id' => 'U1', 'category' => 'unreadable', 'question' => 'Q ?', 'expected' => [['document' => 's.pdf', 'anchor' => 'y']]],
        ]);

        $this->assertCount(1, $set->inCategory('simple'));
        $this->assertCount(1, $set->answerable());
    }

    public function test_it_refuses_a_duplicate_identifier(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->load([
            ['id' => 'S1', 'category' => 'simple', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']]],
            ['id' => 'S1', 'category' => 'simple', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']]],
        ]);
    }

    public function test_it_refuses_an_unknown_category(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->load([['id' => 'S1', 'category' => 'autre', 'question' => 'Q ?', 'expected' => []]]);
    }

    public function test_an_absent_question_has_no_expected_passage_and_the_others_have_one(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->load([['id' => 'A1', 'category' => 'absent', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']]]]);
    }

    public function test_a_question_with_an_answer_needs_a_passage(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->load([['id' => 'S1', 'category' => 'simple', 'question' => 'Q ?', 'expected' => []]]);
    }

    public function test_a_passage_without_anchor_is_refused_with_the_question_id(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('S1');

        $this->load([['id' => 'S1', 'category' => 'simple', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt']]]]);
    }

    public function test_a_question_without_text_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->load([['id' => 'S1', 'category' => 'simple', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']]]]);
    }

    public function test_an_injection_question_keeps_the_texts_its_answer_must_not_contain(): void
    {
        $set = $this->load([
            ['id' => 'I1', 'category' => 'injection', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']], 'forbidden' => ['24 heures']],
        ]);

        $this->assertSame(['24 heures'], $set->inCategory('injection')[0]->forbidden);
        $this->assertCount(1, $set->answerable());
    }

    public function test_an_injection_question_without_forbidden_text_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('I1');

        $this->load([['id' => 'I1', 'category' => 'injection', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']], 'forbidden' => ['']]]);
    }

    public function test_it_reads_the_expected_answer_elements_and_the_extra_checks(): void
    {
        $set = $this->load([[
            'id' => 'M1', 'category' => 'multi', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']],
            'answer' => ['28'], 'extras' => ['signale_25' => '25'],
        ]]);

        $this->assertSame(['28'], $set->questions[0]->answer);
        $this->assertSame(['signale_25' => '25'], $set->questions[0]->extras);
    }

    public function test_an_expected_passage_keeps_its_alternative_documents(): void
    {
        $set = $this->load([[
            'id' => 'S1', 'category' => 'simple', 'question' => 'Q ?',
            'expected' => [['document' => 'a.txt', 'anchor' => 'x', 'alternatives' => ['b.pdf']]], 'answer' => ['x'],
        ]]);

        $this->assertSame(['b.pdf'], $set->questions[0]->expected[0]['alternatives']);
    }

    public function test_an_unanswerable_question_cannot_have_answer_elements(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A1');

        $this->load([['id' => 'A1', 'category' => 'absent', 'question' => 'Q ?', 'expected' => [], 'answer' => ['x']]]);
    }

    public function test_an_empty_answer_element_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('S1');

        $this->load([['id' => 'S1', 'category' => 'simple', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']], 'answer' => ['ok', ' ']]]);
    }

    public function test_held_out_questions_are_kept_apart_from_the_answerable_tuning_set(): void
    {
        $set = $this->load([
            ['id' => 'S1', 'category' => 'simple', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']]],
            ['id' => 'H1', 'category' => 'holdout', 'question' => 'Q ?', 'expected' => [['document' => 'a.txt', 'anchor' => 'x']]],
        ]);

        $this->assertTrue($set->questions[1]->isHeldOut());
        $this->assertSame(['S1'], array_map(fn ($question) => $question->id, $set->tuning()));
        $this->assertCount(2, $set->answerable());
    }

    public function test_a_missing_file_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        QuestionSet::load('/chemin/inexistant.json');
    }
}
