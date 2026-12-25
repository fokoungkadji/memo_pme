<?php

namespace App\Services\Rag\Answering;

use App\Enums\NotFoundKind;

/**
 * Reconnaît la phrase « je ne trouve pas » (RagPromptBuilder::NOT_FOUND_ANSWER) dans une réponse
 * du modèle (tâche 20.5).
 *
 * Règle : la réponse est « introuvable » seulement si elle est ENTIÈREMENT la phrase, après
 * normalisation (minuscules, ni ponctuation, ni guillemets, espaces ramenés à un) ; une citation
 * seule ou un « Réponse : » devant la phrase ne changent rien. Une autre formulation (« Je n'ai pas
 * trouvé… ») n'est PAS reconnue : la mesure de la tâche 20.5 n'en a vu aucune sur les questions sans
 * réponse (voir docs/ai.md). Une vraie réponse suivie de la phrase garde sa réponse et perd la phrase.
 */
class NotFoundAnswer
{
    /**
     * Un numéro de citation : [1], [1, 2], [1-3].
     */
    private const string CITATION = '/\[\d+(?:\s*[,\-–]\s*\d+)*\]/u';

    /**
     * Un libellé seul devant la phrase (« Réponse : ») n'en fait pas une vraie réponse ; toute autre introduction
     * (« Pour la date du contrat : ») est gardée : seule la réponse ENTIÈRE est « introuvable ».
     */
    private const string LABEL = '/^(?:réponse|reponse|résultat|resultat|conclusion|assistant)\s*:$/iu';

    private readonly string $normalizedPhrase;

    private readonly string $trailingPattern;

    public function __construct()
    {
        $this->normalizedPhrase = self::normalize(RagPromptBuilder::NOT_FOUND_ANSWER);
        $words = array_map(fn (string $word): string => preg_quote($word, '/'), explode(' ', $this->normalizedPhrase));
        $this->trailingPattern = '/(?<![\p{L}\p{N}])'.implode('[^\p{L}\p{N}]+', $words).'[^\p{L}\p{N}]*$/iu';
    }

    public function read(string $answer): NotFoundReading
    {
        if (preg_match($this->trailingPattern, $answer, $found, PREG_OFFSET_CAPTURE) !== 1) {
            return new NotFoundReading(NotFoundKind::None, $answer);
        }

        $before = substr($answer, 0, $found[0][1]);
        $kept = (string) preg_replace('/[\s«“"‘\x{2014}\x{2013}-]+$/u', '', $before);
        $introduction = trim((string) preg_replace(self::CITATION, '', $kept));

        if ($introduction === '' || preg_match('/[\p{L}\p{N}]/u', $introduction) !== 1 || preg_match(self::LABEL, $introduction) === 1) {
            return new NotFoundReading(NotFoundKind::Exact, RagPromptBuilder::NOT_FOUND_ANSWER);
        }

        return new NotFoundReading(NotFoundKind::Trailing, $kept);
    }

    /**
     * Vrai tant que le début reçu pourrait encore devenir la phrase : le flux le retient alors, pour ne
     * jamais diffuser une phrase qu'il faudrait retirer. Un début qui s'en écarte (« Je ne trouve pas de
     * date précise… ») est diffusé en entier, sans rien perdre.
     */
    public function couldStillBecomePhrase(string $received): bool
    {
        $normalized = self::normalize($received);

        return $normalized === '' || str_starts_with($this->normalizedPhrase, $normalized);
    }

    private static function normalize(string $text): string
    {
        $lowercase = mb_strtolower($text);

        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $lowercase));
    }
}
