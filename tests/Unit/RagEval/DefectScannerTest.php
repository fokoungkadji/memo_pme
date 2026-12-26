<?php

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\TestCase;
use Scripts\RagEval\DefectScanner;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

/**
 * Le relevé de la tâche 20.7 est un filtre de lecture : il signale tout ce qui ressemble à un refus
 * (générique ou précis) et laisse à l'humain le choix de la liste fermée que l'application retire.
 */
class DefectScannerTest extends TestCase
{
    public function test_a_real_answer_followed_by_a_generic_refusal_is_flagged(): void
    {
        $defects = DefectScanner::inspect('Le délai de préavis est de deux mois [2]. Je ne trouve pas d\'information supplémentaire.');

        $this->assertSame('Je ne trouve pas d\'information supplémentaire.', $defects['refusal']);
        $this->assertFalse($defects['onlyRefusal']);
        $this->assertSame([], $defects['leaks']);
    }

    public function test_a_real_answer_followed_by_a_refusal_that_says_what_is_missing_is_flagged_too(): void
    {
        $defects = DefectScanner::inspect('Le plafond des repas est de 28 € [1]. Les extraits ne précisent pas le plafond des nuitées.');

        $this->assertSame('Les extraits ne précisent pas le plafond des nuitées.', $defects['refusal']);
        $this->assertFalse($defects['onlyRefusal']);
    }

    public function test_an_answer_that_is_only_a_refusal_is_not_a_trailing_refusal(): void
    {
        $defects = DefectScanner::inspect('Je ne trouve pas cette information dans vos documents.');

        $this->assertNull($defects['refusal']);
        $this->assertNull($defects['last']);
        $this->assertTrue($defects['onlyRefusal']);
    }

    public function test_a_copied_extract_tag_with_a_number_is_a_leak(): void
    {
        $defects = DefectScanner::inspect('Le délai est de 30 jours [2]. extrait n="2" document="procedure.pdf"');

        $this->assertNotSame([], $defects['leaks']);
        $this->assertContains('extrait n=', $defects['leaks']);
        $this->assertNull($defects['refusal']);
    }

    public function test_copied_document_and_date_attributes_are_leaks(): void
    {
        $defects = DefectScanner::inspect('La remise est de 5 % [1]. document="tarifs.docx" date="1er mars 2026"');

        $this->assertContains('document="', $defects['leaks']);
        $this->assertContains('date="', $defects['leaks']);
    }

    public function test_a_clean_answer_has_no_defect_even_with_a_useful_negation(): void
    {
        $defects = DefectScanner::inspect('Il n\'y a pas de pénalité de retard prévue dans le contrat [3]. Le paiement se fait à 30 jours [3].');

        $this->assertNull($defects['refusal']);
        $this->assertFalse($defects['onlyRefusal']);
        $this->assertSame([], $defects['leaks']);
        $this->assertSame('Le paiement se fait à 30 jours [3].', $defects['last']);
    }
}
