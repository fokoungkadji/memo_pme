<?php

namespace App\Services\Rag;

/**
 * Lexique d'équivalences générales du vocabulaire d'une PME, pour la recherche par
 * mots-clés : quand la question emploie un terme d'un groupe, les mots des autres termes du groupe
 * forment une requête FULLTEXT à part (KeywordSearch::searchSynonyms()), troisième liste de la fusion
 * de HybridChunkRetriever. La recherche par le sens n'est pas touchée et aucun appel au modèle n'est
 * fait (coût du lexique : quelques microsecondes).
 *
 * Les groupes sont des équivalences courantes (ressources humaines, frais, achats, informatique,
 * locaux), écrites sans partir des questions d'évaluation. Un terme est reconnu comme mot entier
 * (ou expression entière), sans tenir compte de la casse ; les pluriels utiles sont écrits.
 * Mesures et limites : scripts/rag-eval/RAPPORT.md § 16, docs/ai.md § 19.
 */
final class SynonymLexicon
{
    /**
     * @var list<list<string>>
     */
    public const array GROUPS = [
        ['télétravail', 'travail à distance', 'travailler à distance', 'chez moi', 'à la maison', 'depuis mon domicile'],
        ['repas', 'déjeuner', 'dîner', 'restaurant'],
        ['congé', 'congés', 'vacances', 'jours de repos'],
        ['salaire', 'salaires', 'paie', 'paye', 'rémunération'],
        ['patron', 'gérant', 'dirigeant', 'chef d\'entreprise'],
        ['employé', 'employés', 'salarié', 'salariés', 'collaborateur', 'collaborateurs'],
        ['arrêt maladie', 'arrêt de travail', 'certificat médical', 'malade'],
        ['remboursement', 'rembourser', 'rembourse', 'note de frais'],
        ['voiture', 'véhicule', 'automobile'],
        ['démission', 'démissionner', 'quitter l\'entreprise'],
        ['licenciement', 'licencier', 'renvoi'],
        ['ordinateur', 'ordinateurs', 'portable', 'poste informatique'],
        ['virus', 'infecté', 'piratage', 'logiciel malveillant', 'cyberattaque'],
        ['mot de passe', 'identifiant', 'code d\'accès'],
        ['retard', 'en retard', 'pénalités', 'pénalité'],
        ['facture', 'factures', 'facturation', 'facturé'],
        ['devis', 'estimation', 'proposition commerciale'],
        ['fournisseur', 'fournisseurs', 'prestataire', 'prestataires'],
        ['client', 'clients', 'acheteur', 'clientèle'],
        ['horaires', 'heures de travail', 'emploi du temps'],
        ['formation', 'formations', 'stage de formation', 'session de formation'],
        ['accident', 'blessure', 'blessé'],
        ['mutuelle', 'complémentaire santé', 'assurance santé'],
        ['préavis', 'délai de prévenance'],
        ['loyer', 'bail', 'location des locaux'],
        ['garantie', 'service après-vente', 'sav'],
        ['retour', 'retourner', 'renvoyer', 'rétractation'],
        ['absence', 'absent', 'absente'],
        ['réunion', 'comité', 'compte rendu'],
        ['prime', 'primes', 'bonus', 'gratification'],
        ['déplacement', 'déplacements', 'mission', 'voyage professionnel'],
        ['logiciel', 'application', 'outil informatique'],
        ['fabrication', 'production'],
        ['comptable', 'cabinet comptable', 'expert-comptable'],
    ];

    /**
     * Mots à ajouter à la requête par mots-clés pour cette question : les équivalents d'un seul mot
     * des termes reconnus, sans doublon ni mot déjà dans la question. KeywordQuery retire ensuite les
     * mots vides et les mots trop courts.
     *
     * @return list<string>
     */
    public function expansionsFor(string $question): array
    {
        $text = self::normalize($question);
        $questionWords = self::words($text);
        $words = [];

        foreach (self::GROUPS as $group) {
            $present = array_filter($group, fn (string $term): bool => preg_match('/(?<![\p{L}\p{N}])'.preg_quote(self::normalize($term), '/').'(?![\p{L}\p{N}])/u', $text) === 1);

            if ($present === []) {
                continue;
            }

            foreach (array_diff($group, $present) as $term) {
                $word = self::normalize($term);

                if (! self::isSingleWord($word) || in_array($word, $questionWords, true) || in_array($word, $words, true)) {
                    continue;
                }

                $words[] = $word;
            }
        }

        return $words;
    }

    /**
     * Une expression (espace ou apostrophe) déclenche une équivalence mais n'est jamais ajoutée : ses
     * mots courants (« entreprise », « travail », « locaux »…) noyaient les vrais mots-clés de la
     * question (mesures : scripts/rag-eval/RAPPORT.md § 16). Un mot composé avec un tiret compte pour un mot.
     */
    private static function isSingleWord(string $term): bool
    {
        return ! str_contains($term, ' ') && ! str_contains($term, "'");
    }

    private static function normalize(string $text): string
    {
        return mb_strtolower(str_replace(["\u{2019}", "\u{00A0}", "\u{202F}"], ["'", ' ', ' '], $text));
    }

    /**
     * @return list<string>
     */
    private static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', $text, $matches);

        return $matches[0];
    }
}
