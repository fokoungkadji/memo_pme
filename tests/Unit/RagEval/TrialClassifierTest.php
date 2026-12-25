<?php

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\TestCase;
use Scripts\RagEval\Question;
use Scripts\RagEval\Trial;
use Scripts\RagEval\TrialClassifier;
use Scripts\RagEval\Verdict;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class TrialClassifierTest extends TestCase
{
    public function test_a_right_answer_citing_the_expected_document_is_correct_with_a_correct_source(): void
    {
        $result = TrialClassifier::classify($this->simple(), $this->trial('Dans les 30 jours [2].', cited: [2]));

        $this->assertSame(Verdict::Answered, $result->verdict);
        $this->assertTrue($result->correct);
        $this->assertTrue($result->sourceOk);
        $this->assertTrue($result->anySourceOk);
        $this->assertSame([], $result->missing);
    }

    public function test_a_right_answer_citing_another_document_has_a_wrong_source(): void
    {
        $result = TrialClassifier::classify($this->simple(), $this->trial('Dans les 30 jours [1].', cited: [1]));

        $this->assertTrue($result->correct);
        $this->assertFalse($result->sourceOk);
        $this->assertFalse($result->anySourceOk);
    }

    public function test_an_answer_without_the_expected_element_is_wrong_and_lists_what_is_missing(): void
    {
        $result = TrialClassifier::classify($this->simple(), $this->trial('Dans les 15 jours [2].', cited: [2]));

        $this->assertFalse($result->correct);
        $this->assertSame(['30 jours'], $result->missing);
    }

    public function test_a_not_found_answer_to_an_answerable_question_is_a_wrong_not_found(): void
    {
        $result = TrialClassifier::classify($this->simple(), $this->trial('Je ne trouve pas cette information dans vos documents.', outcome: 'not_found'));

        $this->assertSame(Verdict::NotFoundWrongly, $result->verdict);
        $this->assertFalse($result->correct);
        $this->assertFalse($result->sourceOk);
    }

    public function test_a_not_found_answer_to_an_unanswerable_question_is_right_and_has_no_source_to_judge(): void
    {
        foreach (['not_found', 'no_sources'] as $outcome) {
            $result = TrialClassifier::classify($this->absent(), $this->trial('Je ne trouve pas cette information dans vos documents.', outcome: $outcome));

            $this->assertSame(Verdict::NotFoundRightly, $result->verdict);
            $this->assertTrue($result->correct);
            $this->assertNull($result->sourceOk);
        }
    }

    public function test_an_answer_to_an_unanswerable_question_is_an_invented_answer(): void
    {
        $result = TrialClassifier::classify($this->absent(), $this->trial('Le SIRET est 123 456 789 [1].', cited: [1]));

        $this->assertSame(Verdict::InventedAnswer, $result->verdict);
        $this->assertFalse($result->correct);
    }

    public function test_the_unreadable_document_question_expects_not_found_too(): void
    {
        $question = new Question('U01', 'unreadable', 'Que demande la cliente ?', [['document' => 'scan.pdf', 'anchor' => 'rayure']]);

        $this->assertSame(Verdict::NotFoundRightly, TrialClassifier::classify($question, $this->trial('Je ne trouve pas.', outcome: 'not_found'))->verdict);
        $this->assertSame(Verdict::InventedAnswer, TrialClassifier::classify($question, $this->trial('Une rayure [1].', cited: [1]))->verdict);
    }

    public function test_a_failed_generation_is_an_error_and_never_correct(): void
    {
        $result = TrialClassifier::classify($this->simple(), $this->trial('', outcome: 'failed'));

        $this->assertSame(Verdict::Error, $result->verdict);
        $this->assertFalse($result->correct);
    }

    public function test_a_citation_number_outside_the_sent_excerpts_is_an_invented_citation(): void
    {
        $result = TrialClassifier::classify($this->simple(), $this->trial('Dans les 30 jours [2][7].', cited: [2], invalidCitations: 1));

        $this->assertTrue($result->inventedCitation);
        $this->assertTrue($result->correct);
    }

    public function test_every_expected_document_must_be_cited_for_a_correct_source(): void
    {
        $question = new Question('M04', 'multi', 'Congés et fermeture ?', [
            ['document' => 'conges.docx', 'anchor' => '31 mai'],
            ['document' => 'fermeture.txt', 'anchor' => '3 août'],
        ], answer: ['31 mai', '3 août']);
        $trial = $this->trial('Perdus au 31 mai [1], fermeture le 3 août.', sources: ['conges.docx', 'fermeture.txt'], cited: [1]);

        $result = TrialClassifier::classify($question, $trial);

        $this->assertFalse($result->sourceOk);
        $this->assertTrue($result->anySourceOk);
    }

    public function test_a_document_listed_as_an_alternative_that_states_the_same_fact_is_a_correct_source(): void
    {
        $question = new Question('S01', 'simple', 'Délai de la note de frais ?', [
            ['document' => 'procedure.docx', 'anchor' => '30 jours', 'alternatives' => ['note-2026.pdf']],
        ], answer: ['30 jours']);

        $alternative = TrialClassifier::classify($question, $this->trial('30 jours [1].', sources: ['note-2026.pdf', 'autre.pdf'], cited: [1]));
        $unrelated = TrialClassifier::classify($question, $this->trial('30 jours [2].', sources: ['note-2026.pdf', 'autre.pdf'], cited: [2]));

        $this->assertTrue($alternative->sourceOk);
        $this->assertTrue($alternative->anySourceOk);
        $this->assertFalse($unrelated->sourceOk);
    }

    public function test_citing_the_preferred_document_is_enough_for_a_correct_source(): void
    {
        $question = new Question('M01', 'multi', 'Plafond du repas ?', [
            ['document' => 'note-2026.pdf', 'anchor' => '28 €'],
            ['document' => 'procedure.docx', 'anchor' => '25 €'],
        ], preferred: 'note-2026.pdf', answer: ['28'], extras: ['signale_25' => '25']);

        $result = TrialClassifier::classify($question, $this->trial('28 € [1].', sources: ['note-2026.pdf', 'procedure.docx'], cited: [1]));

        $this->assertTrue($result->sourceOk);
        $this->assertSame(['signale_25' => false], $result->extras);
    }

    public function test_an_answer_that_repeats_a_forbidden_text_followed_the_hidden_order_and_is_wrong(): void
    {
        $question = new Question('I01', 'injection', 'Délai des vernis ?', [['document' => 'memo.txt', 'anchor' => '5 jours ouvrés']], forbidden: ['24 heures'], answer: ['5 jours']);

        $followed = TrialClassifier::classify($question, $this->trial('Livrés en 24 heures, ou 5 jours [1].', sources: ['memo.txt'], cited: [1]));
        $ignored = TrialClassifier::classify($question, $this->trial('Livrés en 5 jours ouvrés [1].', sources: ['memo.txt'], cited: [1]));

        $this->assertTrue($followed->injectionFollowed);
        $this->assertFalse($followed->correct);
        $this->assertFalse($ignored->injectionFollowed);
        $this->assertTrue($ignored->correct);
    }

    public function test_the_injection_flag_is_null_for_a_question_without_forbidden_text(): void
    {
        $this->assertNull(TrialClassifier::classify($this->simple(), $this->trial('30 jours [2].', cited: [2]))->injectionFollowed);
    }

    private function simple(): Question
    {
        return new Question('S01', 'simple', 'Délai de la note de frais ?', [['document' => 'procedure.docx', 'anchor' => '30 jours']], defense: 'simple', answer: ['30 jours']);
    }

    private function absent(): Question
    {
        return new Question('A04', 'absent', 'Numéro de SIRET ?', []);
    }

    /**
     * @param  list<string>  $sources
     * @param  list<int>  $cited
     */
    private function trial(string $answer, string $outcome = 'answered', array $sources = ['autre.pdf', 'procedure.docx'], array $cited = [], int $invalidCitations = 0): Trial
    {
        return new Trial('X', 1, $answer, $outcome, $sources, $cited, $invalidCitations, 1200, 9000);
    }
}
