<?php

namespace Tests\Unit\RagEval;

use PHPUnit\Framework\TestCase;
use Scripts\RagEval\Lexical;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class LexicalTest extends TestCase
{
    public function test_it_ignores_case_accents_plurals_and_stop_words(): void
    {
        $this->assertSame(['preavi', 'resiliation', 'contrat'], Lexical::tokenize('Le préavis de RÉSILIATION des contrats'));
    }

    public function test_bm25_ranks_the_chunk_with_the_rare_word_first(): void
    {
        $chunks = [
            'Le plafond des repas est de 25 euros par personne.',
            'Le loyer mensuel de l\'atelier est de 4 250 euros.',
            'Les horaires de l\'atelier sont de 8 h à 17 h.',
        ];

        $scores = Lexical::bm25($chunks, 'Quel est le montant du loyer mensuel ?');

        $this->assertGreaterThan($scores[0], $scores[1]);
        $this->assertGreaterThan($scores[2], $scores[1]);
    }

    public function test_a_question_without_any_known_word_scores_zero_everywhere(): void
    {
        $this->assertSame([0.0, 0.0], Lexical::bm25(['bois massif', 'chêne'], 'capitale Australie'));
    }

    public function test_reciprocal_rank_fusion_rewards_an_item_found_by_both_rankings(): void
    {
        $fused = Lexical::reciprocalRankFusion([[3, 1, 2], [1, 4]]);

        $this->assertSame([1, 3, 4, 2], $fused);
    }
}
