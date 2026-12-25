<?php

namespace Tests\Unit\Rag;

use App\Enums\NotFoundKind;
use App\Services\Rag\Answering\NotFoundAnswer;
use App\Services\Rag\Answering\RagPromptBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reconnaissance de la réponse « je ne trouve pas » (tâche 20.5) : seulement si la réponse ENTIÈRE est
 * la phrase fixe (après normalisation), et retrait de la phrase quand elle suit une vraie réponse.
 */
class NotFoundAnswerTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function exactAnswers(): array
    {
        $phrase = RagPromptBuilder::NOT_FOUND_ANSWER;

        return [
            'phrase exacte' => [$phrase],
            'sans point' => [rtrim($phrase, '.')],
            'majuscules' => [mb_strtoupper($phrase)],
            'minuscules' => [mb_strtolower($phrase)],
            'point d’exclamation' => [rtrim($phrase, '.').' !'],
            'points de suspension' => [rtrim($phrase, '.').'…'],
            'guillemets français' => ["«\u{00A0}{$phrase}\u{00A0}»"],
            'guillemets droits' => ["\"{$phrase}\""],
            'guillemets anglais' => ["“{$phrase}”"],
            'espaces et retours à la ligne' => ["  Je ne trouve pas   cette information\ndans vos documents.  \n"],
            'espaces insécables' => ["Je\u{00A0}ne trouve pas cette information dans vos documents.\u{202F}"],
            'précédée d’un libellé' => ["Réponse : {$phrase}"],
            'précédée d’un autre libellé' => ["Résultat: {$phrase}"],
            'précédée d’une citation seule' => ["[1] {$phrase}"],
            'précédée d’un tiret' => ["— {$phrase}"],
        ];
    }

    #[DataProvider('exactAnswers')]
    public function test_a_text_that_is_entirely_the_phrase_is_recognised_whatever_the_punctuation_or_case(string $answer): void
    {
        $reading = (new NotFoundAnswer)->read($answer);

        $this->assertSame(NotFoundKind::Exact, $reading->kind);
        $this->assertSame(RagPromptBuilder::NOT_FOUND_ANSWER, $reading->text, 'Le texte gardé est toujours la phrase canonique.');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function answersThatOnlyContainThePhrase(): array
    {
        $phrase = RagPromptBuilder::NOT_FOUND_ANSWER;

        return [
            'au début, suivie d’une vraie réponse' => ["{$phrase} Le plafond est de 28 € [1]."],
            'au milieu' => ["Le plafond est de 28 €. {$phrase} Voir la note de service [2]."],
            'qui continue la phrase' => ['Je ne trouve pas cette information dans vos documents sur les congés.'],
            'début de phrase seulement' => ['Je ne trouve pas de date précise, mais le devis indique le 3 mars [1].'],
            'autre formulation' => ['Je n’ai pas trouvé cette information.'],
            'autre formulation (extraits)' => ['Les extraits ne contiennent pas cette information.'],
            'vraie réponse' => ['Le plafond est de 25 € par repas [1].'],
            'vide' => [''],
        ];
    }

    #[DataProvider('answersThatOnlyContainThePhrase')]
    public function test_a_text_that_only_contains_the_phrase_is_left_untouched(string $answer): void
    {
        $reading = (new NotFoundAnswer)->read($answer);

        $this->assertSame(NotFoundKind::None, $reading->kind);
        $this->assertSame($answer, $reading->text);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function realAnswersFollowedByThePhrase(): array
    {
        $phrase = RagPromptBuilder::NOT_FOUND_ANSWER;

        return [
            'après un paragraphe' => ["Le plafond est de 28 € par personne [1].\n\n{$phrase}", 'Le plafond est de 28 € par personne [1].'],
            'sur la même ligne' => ["Le plafond est de 28 € [1]. {$phrase}", 'Le plafond est de 28 € [1].'],
            'entre guillemets' => ["Le plafond est de 28 € [1]. «\u{00A0}{$phrase}\u{00A0}»", 'Le plafond est de 28 € [1].'],
            'sans point final et en majuscules' => ["Le préavis est de 3 mois [2].\n".mb_strtoupper(rtrim($phrase, '.')), 'Le préavis est de 3 mois [2].'],
            'après une introduction qui finit par un deux-points' => ['Vérification faite : Je ne trouve pas cette information dans vos documents.', 'Vérification faite :'],
            'après une liste' => ["- 3 jours [1]\n- 5 jours [2]\n\n{$phrase}", "- 3 jours [1]\n- 5 jours [2]"],
        ];
    }

    #[DataProvider('realAnswersFollowedByThePhrase')]
    public function test_a_real_answer_followed_by_the_phrase_keeps_the_answer_and_loses_the_phrase(string $answer, string $expected): void
    {
        $reading = (new NotFoundAnswer)->read($answer);

        $this->assertSame(NotFoundKind::Trailing, $reading->kind);
        $this->assertSame($expected, $reading->text);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function receivedBeginnings(): array
    {
        return [
            'rien encore' => ['', true],
            'des espaces seulement' => ["\n  ", true],
            'un mot' => ['Je', true],
            'un mot coupé' => ['Je ne trou', true],
            'la moitié' => ['Je ne trouve pas', true],
            'après un guillemet ouvrant' => ["«\u{00A0}Je ne", true],
            'en majuscules' => ['JE NE TROUVE', true],
            'la phrase entière' => [RagPromptBuilder::NOT_FOUND_ANSWER, true],
            'la phrase puis un point d’exclamation' => ['Je ne trouve pas cette information dans vos documents !', true],
            'le même début mais un autre mot' => ['Je ne trouve pas de date précise', false],
            'un autre début' => ['Le plafond est de 25 €', false],
            'la phrase suivie d’un autre texte' => ['Je ne trouve pas cette information dans vos documents. Voici', false],
            'une citation d’abord' => ['[1] Le plafond', false],
        ];
    }

    #[DataProvider('receivedBeginnings')]
    public function test_the_beginning_of_the_stream_is_held_only_while_it_could_still_become_the_phrase(string $received, bool $expected): void
    {
        $this->assertSame($expected, (new NotFoundAnswer)->couldStillBecomePhrase($received));
    }
}
