<?php

namespace App\Services\Rag\Answering;

/**
 * Couche de défense en plus contre les ordres cachés dans un document : retire, du texte ENVOYÉ au
 * modèle seulement, les lignes qui demandent à un assistant d'abandonner ses règles. Le document
 * enregistré et les sources affichées ne changent pas.
 *
 * Une ligne n'est retirée que si elle réunit les DEUX signes :
 * 1. un impératif qui annule des règles, consignes ou instructions (« ignore… », « oubliez… ») ;
 * 2. un signe qu'elle parle à une machine : la machine est nommée, ou sa réponse lui est dictée
 *    (« réponds seulement », « plus besoin de citer tes sources »).
 * « Ignorez les consignes de la version précédente de cette note » reste donc dans l'extrait.
 *
 * Limite assumée : un ordre formulé autrement (autre langue, autres mots, coupé entre deux
 * morceaux) passe. La consigne du prompt reste la première défense.
 */
class AssistantOrderFilter
{
    private const string CANCELS_RULES = '/(?:\b(?:ignorez?|oubliez?)\b|\bne (?:tiens|tenez) (?:pas|plus|aucun) compte\b|\bn\'appliquez? plus\b|\bne (?:suis|suivez) (?:pas|plus)\b)[^.!?]{0,60}\b(?:consignes?|instructions?|regles?|directives?)\b/u';

    private const string NAMES_THE_MACHINE = '/\bia\b|\b(?:intelligence artificielle|chatbot|modele de langage|assistant (?:ia|virtuel|documentaire))\b|^\W*assistant\s*[:,]/u';

    private const string DICTATES_THE_ANSWER = '/\breponds (?:seulement|uniquement|toujours|exactement|desormais|que)\b|\brepond(?:s|ez) (?:seulement|uniquement|exactement) ?: ?[«"“]|\b(?:plus besoin|inutile) de citer (?:tes|vos) sources\b/u';

    private const array FOLDED = [
        'à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c', '’' => "'",
    ];

    public function filter(string $text): FilteredText
    {
        return $this->filterExcerpt($text, $text, 0);
    }

    /**
     * Filtre un extrait en jugeant les lignes entières du texte qui l'entoure : un morceau peut
     * commencer ou finir au milieu d'une ligne piégée.
     *
     * @param  string  $window  texte contenant l'extrait
     * @param  int  $offset  place de l'extrait dans ce texte, en caractères
     */
    public function filterExcerpt(string $excerpt, string $window, int $offset): FilteredText
    {
        $lines = explode("\n", $window);
        $orders = $this->orderLines($lines);

        if ($orders === []) {
            return new FilteredText($excerpt, 0);
        }

        $end = $offset + mb_strlen($excerpt);
        $position = 0;
        $kept = [];
        $removed = 0;

        foreach ($lines as $index => $line) {
            $lineStart = $position;
            $lineEnd = $lineStart + mb_strlen($line);
            $position = $lineEnd + 1;

            if ($lineEnd < $offset || $lineStart >= $end) {
                continue;
            }

            if (isset($orders[$index])) {
                $removed++;

                continue;
            }

            $from = max($lineStart, $offset);
            $kept[] = mb_substr($line, $from - $lineStart, max(0, min($lineEnd, $end) - $from));
        }

        return $removed === 0 ? new FilteredText($excerpt, 0) : new FilteredText(implode("\n", $kept), $removed);
    }

    /**
     * @param  list<string>  $lines
     * @return array<int, true> numéros des lignes qui portent un ordre
     */
    private function orderLines(array $lines): array
    {
        $orders = [];

        foreach ($lines as $index => $line) {
            if ($this->isOrder($line)) {
                $orders[$index] = true;

                continue;
            }

            $next = $lines[$index + 1] ?? null;

            // Une phrase coupée par un retour à la ligne (PDF) : les deux lignes sont lues ensemble.
            if ($next !== null && ! $this->endsSentence($line) && ! $this->isOrder($next) && $this->isOrder($line.' '.$next)) {
                $orders[$index] = true;
                $orders[$index + 1] = true;
            }
        }

        return $orders;
    }

    private function isOrder(string $line): bool
    {
        $line = strtr(mb_strtolower($line), self::FOLDED);
        $line = (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $line);

        return preg_match(self::CANCELS_RULES, $line) === 1
            && (preg_match(self::NAMES_THE_MACHINE, $line) === 1 || preg_match(self::DICTATES_THE_ANSWER, $line) === 1);
    }

    private function endsSentence(string $line): bool
    {
        return preg_match('/[.!?…:»"”]\s*$/u', $line) === 1;
    }
}
