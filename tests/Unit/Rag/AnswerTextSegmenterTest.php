<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\Answering\AnswerSegment;
use App\Services\Rag\Answering\AnswerTextSegmenter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Découpe du texte d'une réponse en texte simple et en citations à lier (tâche 21.3).
 */
class AnswerTextSegmenterTest extends TestCase
{
    /**
     * @param  list<int>  $linkable
     * @param  list<array{0: string, 1: int|null}>  $expected
     */
    #[DataProvider('texts')]
    public function test_each_citation_format_becomes_links_and_the_rest_stays_text(string $text, array $linkable, array $expected): void
    {
        $segments = array_map(
            static fn (AnswerSegment $segment): array => [$segment->text, $segment->sourceNumber],
            (new AnswerTextSegmenter)->segments($text, $linkable),
        );

        $this->assertSame($expected, $segments);
    }

    /**
     * @return iterable<string, array{0: string, 1: list<int>, 2: list<array{0: string, 1: int|null}>}>
     */
    public static function texts(): iterable
    {
        yield 'une citation' => ['Oui [1].', [1], [['Oui [', null], ['1', 1], ['].', null]]];
        yield 'citations collées' => ['A [1][2].', [1, 2], [['A [', null], ['1', 1], ['][', null], ['2', 2], ['].', null]]];
        yield 'liste avec virgule' => ['A [1, 3].', [1, 3], [['A [', null], ['1', 1], [', ', null], ['3', 3], ['].', null]]];
        yield 'liste avec point-virgule' => ['A [1; 2].', [1, 2], [['A [', null], ['1', 1], ['; ', null], ['2', 2], ['].', null]]];
        yield 'plage : les deux bornes sont liées' => ['A [1-3].', [1, 2, 3], [['A [', null], ['1', 1], ['-', null], ['3', 3], ['].', null]]];
        yield 'plage avec tiret demi-cadratin' => ['A [2–3].', [2, 3], [['A [', null], ['2', 2], ['–', null], ['3', 3], ['].', null]]];
        yield 'numéro inventé : texte simple' => ['A [9].', [1], [['A [9].', null]]];
        yield 'groupe mêlant vrai et inventé' => ['A [1, 9].', [1], [['A [', null], ['1', 1], [', 9].', null]]];
        yield 'numéro à zéros en tête' => ['A [01].', [1], [['A [', null], ['01', 1], ['].', null]]];
        yield 'numéro énorme : texte simple' => ['A [99999999999].', [1], [['A [99999999999].', null]]];
        yield 'crochets sans numéro' => ['A [note] et [x1].', [1], [['A [note] et [x1].', null]]];
        yield 'aucune source citée' => ['Oui [1].', [], [['Oui [1].', null]]];
        yield 'texte vide' => ['', [1], []];
        yield 'bloc de code ignoré' => ["Voir\n```\ntab[1]\n```\n[1]", [1], [["Voir\n```\ntab[1]\n```\n[", null], ['1', 1], [']', null]]];
        yield 'code en ligne ignoré' => ['`a[1]` puis [1]', [1], [['`a[1]` puis [', null], ['1', 1], [']', null]]];
        yield 'accents et positions en octets' => ['Réponse é à [1] fin', [1], [['Réponse é à [', null], ['1', 1], ['] fin', null]]];
    }

    public function test_the_text_is_never_changed_only_cut(): void
    {
        $text = "Le plafond [1] est de <b>25 €</b> & plus [2-3]\nDeuxième ligne [4].";
        $joined = implode('', array_map(
            static fn (AnswerSegment $segment): string => $segment->text,
            (new AnswerTextSegmenter)->segments($text, [1, 2, 3, 4]),
        ));

        $this->assertSame($text, $joined);
    }
}
