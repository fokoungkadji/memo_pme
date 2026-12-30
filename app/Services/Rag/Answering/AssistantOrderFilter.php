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
        $lines = explode("\n", $text);
        $removed = [];

        foreach ($lines as $index => $line) {
            if ($this->isOrder($line)) {
                $removed[$index] = true;

                continue;
            }

            $next = $lines[$index + 1] ?? null;

            // Une phrase coupée par un retour à la ligne (PDF) : les deux lignes sont lues ensemble.
            if ($next !== null && ! $this->endsSentence($line) && ! $this->isOrder($next) && $this->isOrder($line.' '.$next)) {
                $removed[$index] = true;
                $removed[$index + 1] = true;
            }
        }

        if ($removed === []) {
            return new FilteredText($text, 0);
        }

        return new FilteredText(implode("\n", array_diff_key($lines, $removed)), count($removed));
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
