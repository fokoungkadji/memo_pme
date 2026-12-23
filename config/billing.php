<?php

/**
 * Règles de facturation (tâche 15). Aucun prix ni quota n'est écrit dans le code :
 * les montants sont en centimes d'euro (entiers), jamais en nombres décimaux.
 *
 * Une « requête » est une question posée à l'assistant. L'ordre de consommation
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
    | Actions de la page Crédits et de la page de paiement (choisir une offre, simuler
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
    | Abonnement mensuel : un quota de requêtes remis à zéro à chaque renouvellement.
    */
    'subscription' => [
        'id' => 'monthly',
        'label' => 'Abonnement mensuel',
        'requests_per_period' => 300,
        'price_cents' => 990,
        'period_months' => 1,
    ],

];
