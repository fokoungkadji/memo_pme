<?php

return [
    'uploaded' => 'Votre document a été ajouté.',
    'saved' => 'Les informations du document ont été enregistrées.',
    'deleted' => 'Le document a été supprimé.',
    'empty_file' => 'Ce fichier est vide.',
    'invalid_type' => 'Ce fichier n’est pas accepté : déposez un document TXT, PDF ou DOCX.',
    'format_not_allowed' => 'Ce format n’est pas autorisé : seuls les fichiers TXT, PDF et DOCX sont acceptés.',
    'extension_mismatch' => 'Le contenu de ce fichier ne correspond pas à son extension (c’est un fichier :type). Renommez-le avec la bonne extension ou choisissez un autre fichier.',
    'upload_failed' => 'Le fichier n’a pas pu être envoyé. Vérifiez qu’il ne dépasse pas :max Mo, puis réessayez dans une minute.',
    'too_large' => 'Le fichier ne doit pas dépasser :max Mo.',
    'types' => [
        'txt' => 'Texte',
        'pdf' => 'PDF',
        'docx' => 'Word',
    ],
    'extraction' => [
        'statuses' => [
            'pending' => 'En attente',
            'processing' => 'Lecture en cours',
            'completed' => 'Texte prêt',
            'failed' => 'Échec',
        ],
        'failures' => [
            'scanned_pdf' => 'Ce PDF semble être une image scannée : le texte n’a pas pu être lu.',
            'protected_pdf' => 'Ce PDF est protégé par un mot de passe : le texte n’a pas pu être lu. Déposez une version sans protection.',
            'corrupted' => 'Ce fichier semble endommagé : le texte n’a pas pu être lu. Ouvrez-le pour vérifier, puis déposez-le de nouveau.',
            'unsafe_archive' => 'Ce fichier Word a une structure inhabituelle : par sécurité, il n’a pas été lu. Enregistrez-le de nouveau depuis Word, puis déposez-le.',
            'no_text' => 'Ce document ne contient aucun texte à lire.',
            'too_much_text' => 'Ce document contient trop de texte pour être traité. Découpez-le en plusieurs fichiers.',
            'timeout' => 'La lecture de ce document a pris trop de temps. Réessayez ; si le problème continue, découpez-le en plusieurs fichiers.',
            'resource_limit' => 'Ce document est trop lourd pour être lu. Découpez-le en plusieurs fichiers, ou enregistrez-le de nouveau sous un format plus simple, puis déposez-le.',
            'unknown' => 'Le texte de ce document n’a pas pu être lu à cause d’une erreur. Réessayez dans quelques instants.',
        ],
        'in_progress' => 'Le texte du document est en cours de lecture. Cette page se met à jour toute seule.',
        'retry' => 'Réessayer',
    ],
    'indexing' => [
        'statuses' => [
            'pending' => 'En attente',
            'processing' => 'Indexation en cours',
            'completed' => 'Indexé',
            'failed' => 'Échec',
        ],
        'failures' => [
            'ai_unavailable' => 'Le service d’analyse est momentanément indisponible. Réessayez dans quelques minutes.',
            'ai_rejected' => 'Le service d’analyse n’a pas pu traiter ce document. Réessayez ; si le problème continue, contactez l’administrateur.',
            'no_content' => 'Ce document ne contient pas assez de texte pour être indexé.',
            'timeout' => 'L’indexation de ce document a pris trop de temps. Réessayez dans quelques minutes.',
            'unknown' => 'L’indexation de ce document a échoué à cause d’une erreur. Réessayez dans quelques instants.',
        ],
        'retry' => 'Réessayer l’indexation',
        'starting' => 'Indexation en cours…',
        'progress' => 'Indexation en cours : :processed / :total morceaux.',
    ],
];
