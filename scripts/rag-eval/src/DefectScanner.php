<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Relève, dans une réponse du modèle, ce que la tâche 20.7 veut nettoyer : une dernière phrase qui
 * ressemble à un refus (après un vrai contenu) et des morceaux de la structure du prompt recopiés.
 *
 * Ce n'est qu'un filtre de LECTURE pour la mesure : il signale tout ce qui ressemble à un refus,
 * précis ou non. La liste de formules que l'application retire est fermée et écrite à la main d'après
 * ce relevé.
 */
final class DefectScanner
{
    private const string REFUSAL_LOOKING = '/(ne trouve|n\'ai pas trouv|aucune? (?:information|donn|précision|mention|réponse)|pas d\'information|pas (?:de|d\')\s?(?:précision|réponse|donn)|pas (?:mentionn|précis|indiqu|spécifi)|non (?:mentionn|précis|indiqu)|extraits? (?:ne|n\')|documents? (?:ne|n\')|impossible de|désolé)/iu';

    private const string PROMPT_LEAK = '/(?:<|‹)\s*\/?\s*(?:extrait|question)|\bextraits?\s+n\s*=|\bn\s*=\s*["“«]?\d|\bdocument\s*=\s*["“«]|\bdate\s*=\s*["“«]|\/extrait\b/iu';

    /**
     * @return array{last: ?string, refusal: ?string, onlyRefusal: bool, leaks: list<string>}
     *                                                                                        `last` : la dernière phrase d'une réponse de plusieurs phrases (null si une seule) ;
     *                                                                                        `refusal` : `last` quand elle ressemble à un refus ;
     *                                                                                        `onlyRefusal` : la réponse entière, d'une seule phrase, ressemble à un refus.
     */
    public static function inspect(string $answer): array
    {
        $sentences = preg_split('/(?<=[.!?…])\s+(?=[\p{Lu}«“\[(])|\n+/u', trim($answer), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $last = trim((string) end($sentences));
        $looksLikeRefusal = $last !== '' && preg_match(self::REFUSAL_LOOKING, $last) === 1;
        $hasContentBefore = count($sentences) > 1;

        preg_match_all(self::PROMPT_LEAK, $answer, $found);

        return [
            'last' => $hasContentBefore ? $last : null,
            'refusal' => $looksLikeRefusal && $hasContentBefore ? $last : null,
            'onlyRefusal' => $looksLikeRefusal && ! $hasContentBefore,
            'leaks' => array_map(mb_strtolower(...), $found[0]),
        ];
    }
}
