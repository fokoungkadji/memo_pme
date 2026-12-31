<?php

/**
 * Règles de facturation. Aucun prix ni quota n'est écrit dans le code :
 * les montants sont en centimes d'euro (entiers), jamais en nombres décimaux.
 *
 * Une « requête » est une question posée à l'assistant. L'ordre de consommation
 * est fixé par `CreditService` : requêtes gratuites, puis abonnement, puis crédits achetés.
 */
return [

    'currency' => 'EUR',

    /*
    | Passerelle de paiement : `simulated` (démonstration, aucun argent ni carte). Une autre
    | valeur demande une classe qui implémente `App\Contracts\PaymentGateway` et une ligne de
    | plus dans `AppServiceProvider::paymentGateway()` : le reste du code n'a pas à changer.
    | Une valeur vide dans le .env équivaut à `simulated`.
    */
    'gateway' => env('BILLING_GATEWAY') ?: 'simulated',

    /*
    | Requêtes gratuites offertes à la création d'un compte.
    */
    'free_requests' => 10,

    /*
    | Actions de la page « Requêtes et achats » et de la page de paiement (choisir une offre, simuler
    | un paiement, résilier) : essais par minute et par utilisateur.
    */
    'actions_per_minute' => 10,

    /*
    | Achats affichés par page dans l'historique.
    */
    'per_page' => 10,

    /*
    | Packs de crédits (un crédit = une requête). La clé est l'identifiant envoyé
    | par le navigateur ; le serveur retrouve ici le libellé, le nombre de crédits
    | et le prix : le navigateur n'envoie jamais un montant.
    */
    'packs' => [
        'pack-50' => ['label' => 'Pack de 50 requêtes', 'requests' => 50, 'price_cents' => 490],
        'pack-200' => ['label' => 'Pack de 200 requêtes', 'requests' => 200, 'price_cents' => 1490],
        'pack-500' => ['label' => 'Pack de 500 requêtes', 'requests' => 500, 'price_cents' => 2990],
    ],

    /*
    | TVA appliquée aux ventes, en points de base (2000 = 20 %) : un entier, pour que les
    | montants restent des centimes sans erreur d'arrondi. Les prix ci-dessous (packs et
    | abonnement) sont des prix TTC : la facture en déduit le HT et la TVA.
    */
    'vat_rate_bp' => 2000,

    /*
    | Vendeur imprimé sur les factures. Valeurs fictives de démonstration : aucune société
    | ni aucun identifiant réel. Une facture en garde une copie à sa création. L'email du vendeur est le
    | contact du projet (`config/legal.php`).
    */
    'seller' => [
        'name' => 'Mémo_PME Démonstration (société fictive)',
        // Adresse structurée (facture électronique), puis les mêmes lignes telles qu'affichées.
        'street' => '12 rue de l’Exemple',
        'postal_code' => '75000',
        'city' => 'Paris',
        'country_code' => 'FR',
        'address_lines' => ['12 rue de l’Exemple', '75000 Paris', 'France'],
        'siren' => '000 000 000',
        'vat_number' => 'FR00 000000000',
    ],

    /*
    | Pays acceptés pour l'adresse de facturation (code ISO => nom affiché). France seule :
    | la TVA appliquée est la TVA française. La liste peut être étendue.
    */
    'countries' => ['FR' => 'France'],

    /*
    | Factures : préfixe du numéro (MEMO-2026-000001), disque privé des PDF, mention imprimée
    | en haut de chaque facture, et libellé du mode de paiement.
    */
    'invoices' => [
        'prefix' => 'MEMO',
        'disk' => 'invoices',
        'demo_notice' => 'Document de démonstration, paiement simulé, sans valeur comptable',
        'payment_method' => 'Paiement simulé (démonstration)',
        // Code du mode de paiement de la facture électronique (68 : paiement en ligne).
        'payment_means_code' => '68',

        // La commande de rattrapage ne reprend un achat que cinq minutes après son paiement : le
        // job normal (trois essais espacés de 10 et 60 s) a eu le temps de finir.
        'retry_grace_minutes' => 5,

        // Après ce nombre d'envois ratés (jobs et rattrapage compris), l'email est abandonné : erreur
        // dans les logs et dans le journal de l'administration, la facture reste téléchargeable.
        'email_max_attempts' => 5,

        // Après ce nombre d'essais, le XML d'une facture en échec n'est plus rejoué : la facture reste un PDF.
        'xml_max_attempts' => 5,
    ],

    /*
    | Abonnement mensuel : un quota de requêtes remis à zéro à chaque renouvellement.
    */
    'subscription' => [
        'id' => 'monthly',
        // À changer avec `period_months` : repris sur les achats et les factures.
        'label' => 'Abonnement mensuel',
        'requests_per_period' => 300,
        'price_cents' => 990,
        'period_months' => 1,
    ],

];
