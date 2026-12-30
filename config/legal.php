<?php

/**
 * Informations publiées sur les pages légales (tâche 14.2). Sources : docs/legal.md.
 *
 * Le nom de l'éditeur est publié à sa demande. Ni son domicile, ni son téléphone, ni son
 * adresse email personnelle ne doivent figurer ici.
 */
return [

    'publisher' => [
        'name' => 'Bezout Fokoung Kadji',
        'quality' => 'étudiant à l’EPITA, dans le cadre d’un projet pédagogique',
    ],

    // Coordonnées publiées par l'EPITA sur https://www.epita.fr/mentions-legales/.
    'host' => [
        'name' => 'SA EPITA',
        'address' => '14/16 rue Voltaire, 94270 Le Kremlin-Bicêtre, France',
        'phone' => '+33 (0)1 44 08 01 01',
    ],

    /*
    | Adresse postale pour exercer les droits sur les données personnelles. Variable
    | facultative : absente ou vide, l'adresse du projet ci-dessous est publiée.
    */
    'contact_address' => env('LEGAL_CONTACT_ADDRESS') ?: '14/16 rue Voltaire, 94270 Le Kremlin-Bicêtre, France',

    // Date affichée en tête des pages : à changer avec leur contenu.
    'updated_on' => '30 décembre 2026',

    // Journaux du serveur web, hors de l'application : réglage logrotate de la VM (docs/legal.md).
    'web_server_log_days' => 14,

];
