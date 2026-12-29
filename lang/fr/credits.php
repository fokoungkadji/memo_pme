<?php

return [
    'insufficient' => 'Vous n’avez plus de requêtes disponibles. Achetez un pack de requêtes ou un abonnement pour continuer.',
    'invalid_offer' => 'Cette offre n’existe pas.',
    'subscription_already_active' => 'Vous avez déjà un abonnement en cours.',
    'payment_succeeded' => 'Paiement simulé réussi : vos requêtes ont été ajoutées.',
    'payment_failed' => 'Paiement simulé échoué : rien n’a été ajouté à votre compte.',
    'already_processed' => 'Ce paiement a déjà été traité : rien n’a été ajouté une seconde fois.',
    'subscription_cancelled' => 'Abonnement résilié : vos requêtes restent utilisables jusqu’à la fin de la période en cours.',
    'billing_address' => [
        'required' => 'Enregistrez votre adresse de facturation avant de payer.',
        'saved' => 'Adresse de facturation enregistrée.',
        'postal_code_format' => 'Le code postal doit comporter 5 chiffres.',
        'siren_format' => 'Le numéro SIREN doit comporter 9 chiffres.',
        'siren_key' => 'Ce numéro SIREN n’existe pas. Vérifiez les chiffres saisis.',
        'vat_format' => 'Le numéro de TVA doit s’écrire « FR » suivi de 11 chiffres.',
        'vat_key' => 'La clé de ce numéro de TVA ne correspond pas à son SIREN.',
        'vat_siren_mismatch' => 'Ce numéro de TVA ne correspond pas au SIREN saisi.',
    ],
    'status' => [
        'pending' => 'En attente',
        'paid' => 'Payé',
        'failed' => 'Échoué',
        'refunded' => 'Remboursé',
    ],
];
