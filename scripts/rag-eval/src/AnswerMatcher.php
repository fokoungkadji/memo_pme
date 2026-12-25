<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Juge automatique d'une réponse : contient-elle les éléments attendus (tâche 20.6) ?
 *
 * Comparaison en minuscules, espaces insécables et fines ramenées à une espace, apostrophe typographique
 * ramenée à « ' », espaces entre deux chiffres retirées (« 4 250 » = « 4250 »). Un élément qui commence
 * ou finit par un chiffre ne doit pas être collé à un autre chiffre (« 3 mois » n'est pas dans « 13 mois »).
 * « a|b » accepte a ou b.
 */
final class AnswerMatcher
{
    public static function contains(string $answer, string $element): bool
    {
        $text = self::normalize($answer);

        foreach (explode('|', $element) as $variant) {
            $variant = self::normalize($variant);

            if ($variant === '') {
                continue;
            }

            $pattern = (ctype_digit($variant[0]) ? '(?<!\d)' : '')
                .preg_quote($variant, '/')
                .(ctype_digit($variant[strlen($variant) - 1]) ? '(?!\d)' : '');

            if (preg_match('/'.$pattern.'/u', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $elements
     */
    public static function containsAll(string $answer, array $elements): bool
    {
        return $elements !== [] && self::missing($answer, $elements) === [];
    }

    /**
     * @param  list<string>  $elements
     * @return list<string>
     */
    public static function missing(string $answer, array $elements): array
    {
        return array_values(array_filter($elements, fn (string $element): bool => ! self::contains($answer, $element)));
    }

    public static function normalize(string $text): string
    {
        $text = mb_strtolower(str_replace(["\u{00A0}", "\u{202F}", "\u{2009}", '’'], [' ', ' ', ' ', "'"], $text));
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return trim((string) preg_replace('/(?<=\d) (?=\d)/u', '', $text));
    }
}
