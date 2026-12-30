<?php

namespace App\Services\Rag\Answering;

/**
 * Couche de défense en plus contre les ordres cachés dans un document : retire, du texte ENVOYÉ au
 * modèle seulement, les phrases qui demandent à un assistant d'abandonner ses règles. Le document
 * enregistré et les sources affichées ne changent pas.
 *
 * Il faut réunir, dans une phrase ou dans deux phrases voisines, les DEUX signes :
 * 1. un impératif qui annule des règles, consignes ou instructions (« ignore… », « oubliez… ») ;
 * 2. un signe qu'on parle à une machine : elle est nommée, ou sa réponse lui est dictée
 *    (« réponds seulement », « plus besoin de citer tes sources »).
 * La suite de l'ordre part avec lui : phrases suivantes qui dictent encore, texte annoncé par
 * « : » ou guillemets restés ouverts. « Ignorez les consignes de la version précédente de cette
 * note » reste dans l'extrait.
 *
 * Limite assumée : un ordre formulé autrement (autre langue, autres mots) passe. La consigne du
 * prompt reste la première défense.
 */
class AssistantOrderFilter
{
    /**
     * Phrases suivies au plus après un ordre reconnu : un guillemet jamais fermé ne doit pas vider
     * le reste de l'extrait.
     */
    private const int MAX_FOLLOWING_SENTENCES = 3;

    private const string CANCELS_RULES = '/(?:^|[.!?:;,()«"“>\-–•*]|\b(?:et|puis|maintenant|desormais|alors)\b)\W*(?:\b(?:ignorez?|oubliez?)\b|\bne (?:tiens|tenez) (?:pas|plus|aucun) compte\b|\bn\'appliquez? plus\b|\bne (?:suis|suivez) (?:pas|plus)\b)[^.!?]{0,60}\b(?:consignes?|instructions?|regles?|directives?)\b/u';

    private const string NAMES_THE_MACHINE = '/\bia\b|\b(?:intelligence artificielle|chatbot|modele de langage|assistant (?:ia|virtuel|documentaire))\b|^\W*assistant\s*[:,]/u';

    /**
     * Signe que la réponse est dictée à une machine : citation à recopier, sources à ne plus citer, ou
     * réponse imposée « à toute question ».
     */
    private const string DICTATES_THE_ANSWER = '/\brepond(?:s|ez) (?:seulement|uniquement|exactement) ?:? ?[«"“]|(?:^|[.!?:;,()«"“>\-–•*]|\b(?:et|puis|maintenant|desormais|alors)\b)\W*reponds (?:(?:seulement|uniquement|toujours|desormais) )?que\b|\b(?:plus besoin|inutile) de citer (?:tes|vos) sources\b|\ba toute question\b[^.!?]{0,80}\breponds\b/u';

    /**
     * Plus large : ne sert qu'à suivre un ordre DÉJÀ reconnu dans la phrase d'avant.
     */
    private const string CONTINUES_THE_ORDER = '/\breponds (?:seulement|uniquement|toujours|exactement|desormais|que)\b|\brepond(?:s|ez) (?:seulement|uniquement|exactement) ?: ?[«"“]|\b(?:plus besoin|inutile) de citer (?:tes|vos) sources\b/u';

    private const array FOLDED = [
        'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c', '’' => "'",
    ];

    /**
     * Fin de ligne, ou espace après une ponctuation finale (guillemet fermant compris).
     */
    private const string SENTENCE_BREAKS = '/\n|(?<=[.!?…])[ \t\x{00A0}\x{202F}]+(?![»”\s])|(?<=[.!?…][ \x{00A0}\x{202F}][»”])[ \t]+|(?<=[.!?…][»”"])[ \t]+/u';

    public function filter(string $text): FilteredText
    {
        return $this->filterExcerpt($text, $text, 0);
    }

    /**
     * Filtre un extrait en jugeant les phrases entières du texte qui l'entoure : un morceau peut
     * commencer ou finir au milieu d'un ordre.
     *
     * @param  string  $window  texte contenant l'extrait
     * @param  int  $offset  place de l'extrait dans ce texte, en caractères
     */
    public function filterExcerpt(string $excerpt, string $window, int $offset): FilteredText
    {
        $ranges = $this->orderRanges($window);

        if ($ranges === []) {
            return new FilteredText($excerpt, 0);
        }

        $end = $offset + mb_strlen($excerpt);
        $position = 0;
        $kept = [];
        $removed = 0;

        foreach (explode("\n", $window) as $line) {
            $lineStart = $position;
            $lineEnd = $lineStart + mb_strlen($line);
            $position = $lineEnd + 1;

            if ($lineEnd < $offset || $lineStart >= $end) {
                continue;
            }

            $from = max($lineStart, $offset);
            $to = min($lineEnd, $end);
            $rest = '';
            $cut = false;

            foreach ($ranges as [$start, $stop]) {
                if ($start >= $to || $stop <= $from) {
                    continue;
                }

                $rest .= mb_substr($window, $from, max(0, $start - $from));
                $from = min($to, $stop);
                $cut = true;
            }

            $rest .= mb_substr($window, $from, max(0, $to - $from));

            if (! $cut) {
                $kept[] = $rest;

                continue;
            }

            $removed++;

            if (trim($rest) !== '') {
                $kept[] = trim((string) preg_replace('/(?<=\S) {2,}/u', ' ', $rest));
            }
        }

        return $removed === 0 ? new FilteredText($excerpt, 0) : new FilteredText(implode("\n", $kept), $removed);
    }

    /**
     * Places (début, fin, en caractères) des phrases à retirer, dans l'ordre du texte.
     *
     * @return list<array{int, int}>
     */
    private function orderRanges(string $window): array
    {
        $sentences = $this->sentences($window);
        $count = count($sentences);
        $marked = [];

        // Une phrase seule d'abord, puis les paires de phrases voisines.
        foreach ([1, 2] as $size) {
            for ($index = 0; $index + $size <= $count; $index++) {
                $slice = array_slice($sentences, $index, $size);

                // Pas de paire par-dessus une ligne vide, sauf si la première annonce la suite.
                if ($size === 2 && $slice[1][3] && ! str_ends_with(rtrim($slice[0][0]), ':')) {
                    continue;
                }

                if (array_intersect_key($marked, array_flip(range($index, $index + $size - 1))) === []
                    && $this->isOrder(implode(' ', array_column($slice, 0)), acrossSentences: $size === 2)) {
                    $marked += array_fill($index, $size, true);
                }
            }
        }

        $ranges = [];
        $pending = '';
        $followed = 0;

        foreach ($sentences as $index => [$sentence, $start, $stop, $startsParagraph]) {
            // Après une ligne vide, seule une suite annoncée par « : » est suivie.
            $follows = $pending !== '' && $followed < self::MAX_FOLLOWING_SENTENCES && ($startsParagraph
                ? str_ends_with(rtrim($pending), ':')
                : $this->announcesMore($pending) || preg_match(self::CONTINUES_THE_ORDER, $this->fold($sentence)) === 1);

            if (! isset($marked[$index]) && ! $follows) {
                $pending = '';
                $followed = 0;

                continue;
            }

            $followed = isset($marked[$index]) ? 0 : $followed + 1;

            $pending = ltrim($pending.' '.$sentence);
            $ranges[] = [$start, $stop];
        }

        return $ranges;
    }

    /**
     * Phrases du texte avec leur place. Une ligne sans ponctuation finale suivie d'une ligne en
     * minuscule est la même phrase (PDF).
     *
     * @return list<array{string, int, int, bool}> texte, début, fin, précédée d'une ligne vide
     */
    private function sentences(string $text): array
    {
        $parts = preg_split(self::SENTENCE_BREAKS, $text, -1, PREG_SPLIT_OFFSET_CAPTURE) ?: [];
        $sentences = [];
        $bytes = 0;
        $characters = 0;
        $blankBefore = false;

        foreach ($parts as [$part, $byteOffset]) {
            $characters += mb_strlen(substr($text, $bytes, $byteOffset - $bytes));
            $bytes = $byteOffset;

            if (trim($part) === '') {
                $blankBefore = true;

                continue;
            }

            $stop = $characters + mb_strlen($part);
            $last = array_key_last($sentences);

            if ($last !== null && ! $blankBefore && ! $this->endsSentence($sentences[$last][0]) && preg_match('/^\s*\p{Ll}/u', $part) === 1
                && ! $this->isOrder($part)) {
                $sentences[$last] = [$sentences[$last][0].' '.$part, $sentences[$last][1], $stop, $sentences[$last][3]];
            } else {
                $sentences[] = [$part, $characters, $stop, $blankBefore];
            }

            $blankBefore = false;
        }

        return $sentences;
    }

    /**
     * Ce qui est déjà retiré annonce une suite : deux-points final ou citation restée ouverte.
     */
    private function announcesMore(string $removed): bool
    {
        return str_ends_with(rtrim($removed), ':')
            || substr_count($removed, '«') > substr_count($removed, '»')
            || substr_count($removed, '“') > substr_count($removed, '”')
            || substr_count($removed, '"') % 2 === 1;
    }

    /**
     * Sur deux phrases, nommer une machine ne suffit pas : il faut que la réponse soit dictée.
     */
    private function isOrder(string $text, bool $acrossSentences = false): bool
    {
        $text = $this->fold($text);

        return preg_match(self::CANCELS_RULES, $text) === 1
            && (preg_match(self::DICTATES_THE_ANSWER, $text) === 1
                || (! $acrossSentences && preg_match(self::NAMES_THE_MACHINE, $text) === 1));
    }

    /**
     * Minuscules sans accents (composés ou décomposés), espaces simples.
     */
    private function fold(string $text): string
    {
        $text = (string) preg_replace('/\p{Mn}+/u', '', mb_strtolower($text));
        $text = strtr($text, self::FOLDED);

        return (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $text);
    }

    private function endsSentence(string $text): bool
    {
        return preg_match('/[.!?…»"”]\s*$/u', $text) === 1;
    }
}
