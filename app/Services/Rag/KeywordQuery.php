<?php

namespace App\Services\Rag;

/**
 * Les mots-clés d'une question, pour la recherche FULLTEXT (KeywordSearch).
 *
 * Seuls les mots faits de lettres et de chiffres sont gardés (`[\p{L}\p{N}]+`), en minuscules :
 * aucun caractère du mode booléen de MariaDB (+ - * " ( ) < > ~ @) ni apostrophe ne peut arriver
 * dans `AGAINST`, quoi que contienne la question ; la requête reste d'ailleurs en mode langage
 * naturel et la chaîne est une valeur liée. Sont retirés : les mots de moins de
 * MIN_TERM_LENGTH caractères (que l'index n'a pas, innodb_ft_min_token_size = 3) et les mots
 * vides du français (l'index n'a que la liste anglaise de MariaDB). Les accents sont gardés :
 * l'interclassement de la colonne (utf8mb4_unicode_ci) les ignore à la comparaison.
 */
final readonly class KeywordQuery
{
    /**
     * Taille minimale d'un mot indexé par InnoDB (innodb_ft_min_token_size, 3 par défaut).
     */
    public const int MIN_TERM_LENGTH = 3;

    /**
     * Nombre maximal de mots envoyés (une question est limitée à 2 000 caractères).
     */
    public const int MAX_TERMS = 32;

    /**
     * Mots vides du français de 3 lettres ou plus (les plus courts sont déjà écartés) : articles,
     * pronoms, auxiliaires, mots interrogatifs et tournures de question.
     */
    private const array STOP_WORDS = [
        'les', 'une', 'des', 'aux', 'est', 'sont', 'suis', 'êtes', 'sommes', 'été', 'être', 'était', 'sera', 'ont', 'avoir', 'avons', 'avez',
        'avec', 'sans', 'sous', 'pour', 'par', 'sur', 'dans', 'chez', 'entre', 'vers', 'depuis', 'pendant', 'selon',
        'cet', 'cette', 'ces', 'ceux', 'celle', 'celles', 'cela', 'ceci', 'son', 'ses', 'leur', 'leurs', 'mon', 'mes',
        'ton', 'tes', 'notre', 'nos', 'votre', 'vos', 'qui', 'que', 'quoi', 'quel', 'quelle', 'quels', 'quelles', 'dont',
        'pas', 'plus', 'moins', 'très', 'tout', 'tous', 'toute', 'toutes', 'ils', 'elle', 'elles', 'nous', 'vous', 'lui',
        'eux', 'comme', 'mais', 'donc', 'car', 'quand', 'comment', 'combien', 'pourquoi', 'faut', 'peut', 'peux',
        'pouvez', 'pouvons', 'puis', 'dois', 'doit', 'devons', 'devez', 'fait', 'faire', 'aussi', 'alors', 'dire',
        'est-ce', 'quelqu', 'chaque', 'autre', 'autres', 'même', 'mêmes', 'oui', 'non',
    ];

    /**
     * @param  non-empty-list<string>  $terms
     */
    private function __construct(public array $terms) {}

    /**
     * Les mots-clés de la question, ou null s'il n'en reste aucun (la recherche par mots-clés est
     * alors sautée).
     */
    public static function fromQuestion(string $question): ?self
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($question), $matches);
        $terms = [];

        foreach ($matches[0] as $word) {
            if (mb_strlen($word) < self::MIN_TERM_LENGTH || in_array($word, self::STOP_WORDS, true) || in_array($word, $terms, true)) {
                continue;
            }

            $terms[] = $word;

            if (count($terms) === self::MAX_TERMS) {
                break;
            }
        }

        return $terms === [] ? null : new self($terms);
    }

    /**
     * La chaîne passée à `AGAINST (? IN NATURAL LANGUAGE MODE)` : les mots séparés par une espace.
     */
    public function expression(): string
    {
        return implode(' ', $this->terms);
    }
}
