<?php

namespace App\Services\Rag\Answering;

/**
 * Découpe le texte d'une réponse en texte simple et en numéros de citation à lier (docs/ai.md § 23).
 *
 * Les groupes sont reconnus par le même motif que `CitationParser` (`[1]`, `[1][2]`, `[1, 2]`, `[1-3]`) et
 * les blocs de code sont ignorés de la même façon. Dans un groupe, chaque numéro qui correspond à une
 * source citée devient un lien (une plage lie ses deux bornes) ; les crochets, les séparateurs et tout
 * numéro inventé restent du texte simple.
 */
final class AnswerTextSegmenter
{
    public function __construct(private readonly CitationParser $parser = new CitationParser) {}

    /**
     * @param  list<int>  $linkableNumbers  Numéros des sources citées affichées sous la réponse.
     * @param  array<int, int>  $displayNumbers  Numéro à écrire à la place d'un numéro de citation.
     * @return list<AnswerSegment>
     */
    public function segments(string $text, array $linkableNumbers, array $displayNumbers = []): array
    {
        if ($text === '' || $linkableNumbers === []) {
            return $text === '' ? [] : [new AnswerSegment($text)];
        }

        $masked = $this->parser->maskCode($text);

        if (preg_match_all(CitationParser::GROUP_PATTERN, $masked, $groups, PREG_OFFSET_CAPTURE) === false) {
            return [new AnswerSegment($text)];
        }

        $segments = [];
        $cursor = 0;

        foreach ($groups[0] as [$group, $offset]) {
            $this->append($segments, substr($text, $cursor, $offset - $cursor));
            $this->appendGroup($segments, substr($text, $offset, strlen($group)), $linkableNumbers, $displayNumbers);
            $cursor = $offset + strlen($group);
        }

        $this->append($segments, substr($text, $cursor));

        return $segments;
    }

    /**
     * @param  list<AnswerSegment>  $segments
     * @param  list<int>  $linkableNumbers
     * @param  array<int, int>  $displayNumbers
     */
    private function appendGroup(array &$segments, string $group, array $linkableNumbers, array $displayNumbers): void
    {
        $pieces = preg_split('/(\d+)/', $group, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$group];

        foreach ($pieces as $index => $piece) {
            if ($index % 2 === 0) {
                $this->append($segments, $piece);

                continue;
            }

            $number = $this->toNumber($piece);

            if ($number !== null && in_array($number, $linkableNumbers, true)) {
                $segments[] = new AnswerSegment((string) ($displayNumbers[$number] ?? $piece), $number);
            } else {
                $this->append($segments, $piece);
            }
        }
    }

    /**
     * Ajoute du texte simple, en le fusionnant avec le texte simple qui précède.
     *
     * @param  list<AnswerSegment>  $segments
     */
    private function append(array &$segments, string $text): void
    {
        if ($text === '') {
            return;
        }

        $lastIndex = array_key_last($segments);

        if ($lastIndex !== null && $segments[$lastIndex]->sourceNumber === null) {
            $segments[$lastIndex] = new AnswerSegment($segments[$lastIndex]->text.$text);

            return;
        }

        $segments[] = new AnswerSegment($text);
    }

    private function toNumber(string $digits): ?int
    {
        $significant = ltrim($digits, '0');

        if ($significant === '' || strlen($significant) > CitationParser::MAX_DIGITS) {
            return null;
        }

        return (int) $significant;
    }
}
