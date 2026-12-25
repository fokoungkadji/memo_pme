<?php

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Scripts\RagEval\AnswerMatcher;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class AnswerMatcherTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function cases(): array
    {
        return [
            'mot exact' => ['30 jours', 'Il faut la déposer dans les 30 jours [1].', true],
            'casse ignorée' => ['atelierplan', 'Le logiciel AtelierPlan [2].', true],
            'espace insécable' => ['30 jours', "dans les 30\u{00A0}jours", true],
            'espace fine dans un nombre' => ['4 250', "4\u{202F}250 € par mois", true],
            'nombre écrit sans espace' => ['4 250', 'un loyer de 4250 €', true],
            'apostrophe typographique' => ["chef d'atelier", 'le chef d’atelier', true],
            'variante acceptée' => ['48 heures|48 h', 'sous 48 h', true],
            'aucune variante' => ['48 heures|48 h', 'sous deux jours', false],
            'pas collé à un autre chiffre à gauche' => ['3 mois', 'un préavis de 13 mois', false],
            'pas collé à un autre chiffre à droite' => ['12', 'une équipe de 120 personnes', false],
            'décimales après le nombre' => ['28', 'plafond de 28,00 € [1]', true],
            'nombre décimal complet' => ['8 623,20', 'Le total est de 8 623,20 € TTC.', true],
            'décimale différente' => ['8 623,20', 'Le total est de 8 623,25 €.', false],
        ];
    }

    #[DataProvider('cases')]
    public function test_it_finds_an_expected_element_in_an_answer(string $element, string $answer, bool $found): void
    {
        $this->assertSame($found, AnswerMatcher::contains($answer, $element));
    }

    public function test_every_element_is_required(): void
    {
        $answer = 'Fermeture du 3 août au 21 août.';

        $this->assertTrue(AnswerMatcher::containsAll($answer, ['3 août', '21 août']));
        $this->assertFalse(AnswerMatcher::containsAll($answer, ['3 août', '28 août']));
        $this->assertSame(['28 août'], AnswerMatcher::missing($answer, ['3 août', '28 août']));
    }

    public function test_an_empty_list_of_elements_is_never_satisfied(): void
    {
        $this->assertFalse(AnswerMatcher::containsAll('une réponse', []));
    }
}
