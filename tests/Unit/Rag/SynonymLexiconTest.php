<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\SynonymLexicon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SynonymLexiconTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function equivalences(): array
    {
        return [
            'expression de plusieurs mots' => ['Puis-je travailler depuis chez moi ?', 'télétravail'],
            'mot seul' => ['Combien pour un déjeuner ?', 'repas'],
            'dans les deux sens' => ['Quel est le plafond des repas ?', 'déjeuner'],
            'casse ignorée' => ['Mes VACANCES de cet été', 'congés'],
            'apostrophe typographique' => ['Que faire en cas d’arrêt maladie ?', 'malade'],
        ];
    }

    #[DataProvider('equivalences')]
    public function test_a_question_term_brings_the_words_of_its_equivalents(string $question, string $expectedWord): void
    {
        $this->assertContains($expectedWord, (new SynonymLexicon)->expansionsFor($question));
    }

    /**
     * Une expression de plusieurs mots déclenche une équivalence mais n'est jamais ajoutée : ses mots
     * courants (« entreprise », « travail », « locaux »…) noyaient les vrais mots-clés (mesure 20.6).
     */
    public function test_only_single_word_equivalents_are_added(): void
    {
        $expansions = (new SynonymLexicon)->expansionsFor('Le télétravail est-il possible ?');

        $this->assertSame([], array_intersect(['travail', 'distance', 'travailler', 'chez', 'maison', 'domicile'], $expansions));
        $this->assertContains('gérant', (new SynonymLexicon)->expansionsFor('Qui remplace le patron ?'));
        $this->assertNotContains('entreprise', (new SynonymLexicon)->expansionsFor('Qui remplace le patron ?'));
    }

    public function test_a_term_only_matches_a_whole_word(): void
    {
        $this->assertNotContains('déjeuner', (new SynonymLexicon)->expansionsFor('Faut-il repasser les nappes ?'));
    }

    public function test_a_question_without_any_known_term_gets_nothing(): void
    {
        $this->assertSame([], (new SynonymLexicon)->expansionsFor('Quelle est la capitale de l’Australie ?'));
    }

    public function test_words_already_in_the_question_are_not_added_again(): void
    {
        $expansions = (new SynonymLexicon)->expansionsFor('Le repas ou le déjeuner ?');

        $this->assertNotContains('repas', $expansions);
        $this->assertNotContains('déjeuner', $expansions);
        $this->assertSame(array_values(array_unique($expansions)), $expansions);
    }

    public function test_the_lexicon_has_about_thirty_general_groups_and_no_term_in_two_groups(): void
    {
        $terms = array_merge(...SynonymLexicon::GROUPS);

        $this->assertGreaterThanOrEqual(30, count(SynonymLexicon::GROUPS));
        $this->assertSame(array_values(array_unique($terms)), $terms);

        foreach (SynonymLexicon::GROUPS as $group) {
            $this->assertGreaterThanOrEqual(2, count($group));
        }
    }
}
