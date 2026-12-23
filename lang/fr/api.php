<?php

return [
    'errors' => [
        'unauthenticated' => 'Jeton d’accès absent, invalide, expiré ou révoqué.',
        'account_inactive' => 'Ce compte est désactivé.',
        'email_not_verified' => 'Validez votre adresse email avant d’utiliser l’API.',
        'missing_ability' => 'Ce jeton n’a pas le droit nécessaire : :abilities.',
        'forbidden' => 'Action non autorisée.',
        'not_found' => 'Ressource introuvable.',
        'method_not_allowed' => 'Méthode HTTP non autorisée pour cette adresse.',
        'payload_too_large' => 'La requête est trop volumineuse : le fichier ne doit pas dépasser :max Mo.',
        'validation_failed' => 'Les données envoyées ne sont pas valides.',
        'too_many_requests' => 'Trop de requêtes. Réessayez dans :seconds secondes.',
        'upload_limit' => 'Trop de documents déposés. Réessayez dans :seconds secondes.',
        'server_error' => 'Une erreur interne est survenue. Réessayez plus tard.',
        'service_unavailable' => 'Le service est momentanément indisponible. Réessayez plus tard.',
        'http_error' => 'La requête n’a pas pu être traitée.',
    ],

    'abilities' => [
        'DocumentsRead' => 'Lire mes documents',
        'DocumentsWrite' => 'Ajouter et supprimer des documents',
        'AiRead' => 'Lire mon historique IA',
    ],

    'lifetimes' => [
        'ThirtyDays' => '30 jours',
        'NinetyDays' => '90 jours',
        'Never' => 'Sans expiration',
    ],
];
