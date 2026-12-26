<?php

namespace App\Services\Rag\Answering;

/**
 * Retire d'une réponse du modèle la structure du prompt qu'il a recopiée (tâche 20.7) : balises
 * `<extrait …>`, `</extrait>`, `<question>` (ou leur forme neutralisée `‹extrait …›`) et attributs
 * `n="2"`, `document="…"`, `date="…"` (avec ou sans le mot « extrait » devant).
 *
 * Ce que ce nettoyage ne fait JAMAIS :
 *  - toucher aux citations `[1]`, `[1][2]`, `[1, 2]`, `[1-3]` ;
 *  - toucher au code (blocs et code en ligne) ;
 *  - retirer une phrase de refus (« Je ne trouve pas d'information sur… »), même en fin de réponse :
 *    la mesure de la tâche 20.7 a montré que ce refus est souvent le doute du modèle sur une valeur
 *    fausse, et que le retirer ferait paraître sûre une réponse fausse ou cacherait un vrai manque ;
 *  - changer une réponse qui ne contient aucune de ces structures : elle est rendue telle quelle.
 *
 * Le texte mesuré (e2e-eval, 235 essais) n'avait aucune de ces fuites : les séquences d'arrêt de
 * RagPromptBuilder suffisent presque toujours. Ce nettoyage couvre le cas rare.
 */
class AnswerCleaner
{
    /**
     * Valeur entre guillemets droits, anglais ou français, sur une seule ligne (jamais d'apostrophe).
     */
    private const string QUOTED = '(?:"[^"\n]*"|“[^”\n]*”|«[^»\n]*»)';

    /**
     * Balise `<extrait …>`, `</extrait>`, `<question>` ou `‹extrait …›` : avec au moins un attribut `nom=valeur`
     * (chevron fermant facultatif) ou avec son chevron fermant. Un simple `<question` dans un texte n'en est pas une.
     */
    private const string TAG = '[<‹]\s*\/?\s*(?:extrait|question)\b(?:(?:\s+\w+\s*=\s*'.self::QUOTED.')+\s*\/?\s*[>›]?|\s*\/?\s*[>›])';

    /**
     * Attributs recopiés sans chevron : `n="2"` (chiffres seulement), `document="…"`, `date="…"`, collés au `=` comme
     * dans le prompt, éventuellement précédés du mot « extrait ».
     */
    private const string ATTRIBUTE = '(?:\bextraits?\s+)?\b(?:n="\d+"|(?:document|date)='.self::QUOTED.')';

    /**
     * Le texte nettoyé, ou le texte reçu tel quel quand il n'y a rien à retirer.
     */
    public function clean(string $answer): string
    {
        $segments = preg_split('/(```.*?(?:```|\z)|~~~.*?(?:~~~|\z)|`[^`\n]+`)/su', $answer, -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($segments === false) {
            return $answer;
        }

        $changed = false;

        foreach ($segments as $index => $segment) {
            $isCode = $index % 2 === 1;

            if ($isCode || $segment === '') {
                continue;
            }

            $cleaned = $this->cleanProse($segment);

            if ($cleaned !== $segment) {
                $segments[$index] = $cleaned;
                $changed = true;
            }
        }

        return $changed ? trim(implode('', $segments)) : $answer;
    }

    /**
     * Retire les structures d'un morceau de texte hors code ; l'espace qui les entourait devient une seule
     * espace si du texte reste des deux côtés, sinon disparaît.
     */
    private function cleanProse(string $text): string
    {
        $pattern = '/([ \t]*)(?:'.self::TAG.'|'.self::ATTRIBUTE.')([ \t]*)/iu';

        return preg_replace_callback(
            $pattern,
            fn (array $found): string => $found[1] !== '' && $found[2] !== '' ? ' ' : '',
            $text,
        ) ?? $text;
    }
}
