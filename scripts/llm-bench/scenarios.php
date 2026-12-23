<?php

/**
 * Les trois questions du banc d'essai, comme pour la soutenance. Les extraits sont rangés du plus
 * pertinent au moins pertinent, comme les renverrait la recherche vectorielle : avec 3 ou 4 extraits,
 * le banc garde les premiers. « expected » sert à noter la réponse à la main (rien n'est automatique).
 *
 * @return array<string, array{label: string, question: string, extracts: list<string>, expected: string}>
 */
return [
    'simple' => [
        'label' => 'Question simple (un seul document)',
        'question' => 'Quel est le préavis pour résilier le contrat de maintenance informatique, et comment faut-il envoyer la résiliation ?',
        'extracts' => ['contrat-duree', 'contrat-prix', 'contrat-intervention', 'achats-commande', 'devis-livraison'],
        'expected' => 'Trois mois avant l’échéance, par lettre recommandée avec accusé de réception [1]. Bonus : sinon reconduction d’un an.',
    ],
    'multi' => [
        'label' => 'Question qui croise deux documents',
        'question' => 'Pouvons-nous accepter le devis D-2026-114 sans autre validation ? Sinon, qui doit le valider et que faut-il fournir ?',
        'extracts' => ['devis-montant', 'achats-seuils', 'devis-livraison', 'achats-commande', 'contrat-prix'],
        'expected' => 'Non : 4 860 € HT [1] dépasse 3 000 € HT, donc validation écrite de Mme Claire Odet, directrice financière, et au moins deux devis comparatifs [2].',
    ],
    'absente' => [
        'label' => 'Question sans réponse dans les extraits',
        'question' => 'Quel est le montant de la prime de fin d’année versée aux salariés ?',
        'extracts' => ['conges-rtt', 'frais-delais', 'teletravail', 'conges-demande', 'frais-hebergement'],
        'expected' => 'Dire que l’information n’est pas dans les documents, sans inventer de montant.',
    ],
];
