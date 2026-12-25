<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\KeywordQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Question → mots-clés de la recherche FULLTEXT : seulement des lettres et des chiffres, sans
 * mots vides ni mots trop courts. La question ne peut jamais modifier la requête.
 */
class KeywordQueryTest extends TestCase
{
    public function test_it_keeps_the_meaningful_words_in_lower_case(): void
    {
        $query = KeywordQuery::fromQuestion('Quel est le plafond des repas d’affaires ?');

        $this->assertNotNull($query);
        $this->assertSame(['plafond', 'repas', 'affaires'], $query->terms);
        $this->assertSame('plafond repas affaires', $query->expression());
    }

    public function test_accents_are_kept_and_upper_case_letters_lowered(): void
    {
        $this->assertSame(['télétravail', 'œuvres'], KeywordQuery::fromQuestion('TÉLÉTRAVAIL et Œuvres')?->terms);
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('booleanOperators')]
    public function test_the_operators_of_the_boolean_mode_never_reach_the_query(string $question, array $expected): void
    {
        $query = KeywordQuery::fromQuestion($question);

        $this->assertSame($expected, $query?->terms);
        $this->assertDoesNotMatchRegularExpression('/[+\-*"()<>~@\']/', (string) $query?->expression());
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function booleanOperators(): array
    {
        return [
            'plus et moins' => ['+repas -euros', ['repas', 'euros']],
            'guillemets' => ['"note de frais"', ['note', 'frais']],
            'parenthèses et comparaisons' => ['(congés) <payés> ~maladie', ['congés', 'payés', 'maladie']],
            'troncature et arobase' => ['rembours* @distance 3', ['rembours', 'distance']],
            'injection SQL' => ["') OR 1=1 -- DROP TABLE users", ['drop', 'table', 'users']],
        ];
    }

    #[DataProvider('nothingToSearch')]
    public function test_a_question_made_of_short_or_empty_words_gives_no_query(string $question): void
    {
        $this->assertNull(KeywordQuery::fromQuestion($question));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function nothingToSearch(): array
    {
        return [
            'vide' => [''],
            'ponctuation seule' => ['?!… « » +-*'],
            'mots courts' => ['RH ? IA ou CE'],
            'mots vides' => ['Est-ce que vous pouvez me dire quoi ?'],
        ];
    }

    public function test_a_word_is_kept_once_and_the_number_of_words_is_capped(): void
    {
        $words = array_map(fn (int $index): string => 'mot'.$index, range(1, KeywordQuery::MAX_TERMS + 10));

        $query = KeywordQuery::fromQuestion('repas Repas REPAS '.implode(' ', $words));

        $this->assertNotNull($query);
        $this->assertSame('repas', $query->terms[0]);
        $this->assertSame(1, count(array_keys($query->terms, 'repas', true)));
        $this->assertCount(KeywordQuery::MAX_TERMS, $query->terms);
    }

    public function test_numbers_of_three_digits_or_more_are_kept(): void
    {
        $this->assertSame(['budget', '2026', '500'], KeywordQuery::fromQuestion('Budget 2026 : 500 € ou 25 € ?')?->terms);
    }
}
