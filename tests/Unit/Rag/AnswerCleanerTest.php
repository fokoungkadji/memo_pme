<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\Answering\AnswerCleaner;
use App\Services\Rag\Answering\CitationParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Nettoyage des réponses (tâche 20.7) : seules les balises et attributs du prompt recopiés par le
 * modèle sont retirés. Aucune phrase de refus n'est jamais retirée (décision de la tâche : un refus
 * final est le doute du modèle, le cacher ferait paraître sûre une réponse fausse).
 */
class AnswerCleanerTest extends TestCase
{
    private AnswerCleaner $cleaner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleaner = new AnswerCleaner;
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function leakedStructure(): array
    {
        return [
            'balise ouvrante complète' => [
                'Le délai est de 30 jours [2]. <extrait n="2" document="procedure.pdf" date="1er mars 2026">',
                'Le délai est de 30 jours [2].',
            ],
            'balise fermante' => ['Le délai est de 30 jours [2]. </extrait>', 'Le délai est de 30 jours [2].'],
            'balise du prompt neutralisée' => ['Le délai est de 30 jours [2]. ‹extrait n="2"›', 'Le délai est de 30 jours [2].'],
            'extrait n= sans chevron' => ['Le délai est de 30 jours [2]. extrait n="2"', 'Le délai est de 30 jours [2].'],
            'n= seul' => ['Le délai est de 30 jours [2]. n="2"', 'Le délai est de 30 jours [2].'],
            'document= et date=' => [
                'La remise est de 5 % [1]. document="tarifs.docx" date="1er mars 2026"',
                'La remise est de 5 % [1].',
            ],
            'document= seul' => ['La remise est de 5 % [1]. document="tarifs.docx"', 'La remise est de 5 % [1].'],
            'date= seule' => ['La remise est de 5 % [1]. date="1er mars 2026"', 'La remise est de 5 % [1].'],
            'guillemets français' => ['La remise est de 5 % [1]. document=« tarifs.docx »', 'La remise est de 5 % [1].'],
            'au milieu de la phrase' => ['Selon extrait n="2" le délai est de 30 jours [2].', 'Selon le délai est de 30 jours [2].'],
            'balise question' => ['Le délai est de 30 jours [2]. <question>', 'Le délai est de 30 jours [2].'],
            'sur une ligne à part' => ["Le délai est de 30 jours [2].\n\nextrait n=\"2\" document=\"a.pdf\"", 'Le délai est de 30 jours [2].'],
        ];
    }

    #[DataProvider('leakedStructure')]
    public function test_each_leaked_piece_of_the_prompt_structure_is_removed(string $answer, string $expected): void
    {
        $this->assertSame($expected, $this->cleaner->clean($answer));
    }

    public function test_an_answer_made_only_of_structure_becomes_empty(): void
    {
        $this->assertSame('', $this->cleaner->clean('<extrait n="1" document="a.pdf" date="1er mars 2026"></extrait>'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function answersThatMustNotChange(): array
    {
        return [
            'réponse propre avec citations' => ["Le délai est de 30 jours [2].\n\nLe plafond est de 28 € [1][3]."],
            'le mot extrait dans une phrase' => ["Selon l'extrait [2], le délai est de 30 jours. Le document le plus récent date du 1er mars 2026."],
            'document et date dans le texte' => ['Le document du 1er mars 2026 indique que la date limite est le 25.'],
            'négation utile' => ['Il n\'y a pas de pénalité de retard prévue dans le contrat [3].'],
            'refus final générique' => ["Le délai est de 30 jours [2].\n\nJe ne trouve pas d'information sur le nombre de jours supplémentaires."],
            'refus final qui précise ce qui manque' => ['Le plafond des repas est de 28 € [1]. Je ne trouve pas d\'information sur les nuitées.'],
            'réponse qui n\'est qu\'un refus' => ['Je ne trouve pas cette information dans vos documents.'],
            'espaces et sauts de ligne gardés' => ["Premier point  [1].\n\n\n- deuxième point [2]\n"],
            'question dans une phrase' => ['Une comparaison s\'écrit si a <question mark ou si b <extrait seul, sans balise.'],
            'attribut entre apostrophes' => ["Le champ date='1er mars' reste tel quel."],
            'texte vide' => [''],
        ];
    }

    #[DataProvider('answersThatMustNotChange')]
    public function test_an_answer_without_leaked_structure_is_returned_exactly_as_received(string $answer): void
    {
        $this->assertSame($answer, $this->cleaner->clean($answer));
    }

    public function test_code_is_left_alone(): void
    {
        $inline = 'Écrivez `n="2"` puis `document="a.pdf"` dans le fichier [1].';
        $block = "Exemple [1] :\n\n```\n<extrait n=\"2\" document=\"a.pdf\">\n```";

        $this->assertSame($inline, $this->cleaner->clean($inline));
        $this->assertSame($block, $this->cleaner->clean($block));
    }

    public function test_citations_are_read_the_same_after_cleaning(): void
    {
        $parser = new CitationParser;
        $answer = 'Le délai est de 30 jours [2]. Le plafond est de 28 € [1, 3] et [2-3]. extrait n="2" document="a.pdf" date="1er mars 2026"';

        $cleaned = $this->cleaner->clean($answer);

        $this->assertSame('Le délai est de 30 jours [2]. Le plafond est de 28 € [1, 3] et [2-3].', $cleaned);
        $this->assertSame($parser->parse($answer, 3)->numbers, $parser->parse($cleaned, 3)->numbers);
        $this->assertSame([2, 1, 3], $parser->parse($cleaned, 3)->numbers);
    }

    public function test_a_citation_next_to_a_leak_is_kept(): void
    {
        $this->assertSame('Le délai est de 30 jours [2][3].', $this->cleaner->clean('Le délai est de 30 jours [2]<extrait n="2">[3].'));
    }
}
