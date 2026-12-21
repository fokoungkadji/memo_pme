<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Disque des documents déposés
    |--------------------------------------------------------------------------
    |
    | Disque privé (config/filesystems.php), jamais servi par HTTP : le fichier
    | d'origine ne sort que par la route de téléchargement, après contrôle de la
    | DocumentPolicy. Le dépôt, la suppression d'un document et la suppression
    | d'un compte lisent tous cette clé.
    |
    */

    'disk' => env('DOCUMENT_DISK', 'documents'),

    /*
    |--------------------------------------------------------------------------
    | Taille maximale d'un document (Ko)
    |--------------------------------------------------------------------------
    |
    | Appliquée au dépôt et à l'envoi temporaire de Livewire. PHP doit accepter
    | des envois au moins aussi gros (upload_max_filesize et post_max_size).
    |
    */

    'max_size_kb' => (int) env('DOCUMENT_MAX_SIZE_KB', 10240),

    /*
    |--------------------------------------------------------------------------
    | Liste et limite de dépôt
    |--------------------------------------------------------------------------
    */

    'per_page' => 10,

    'uploads_per_hour' => 20,

    // Envois temporaires de Livewire par minute et par utilisateur (fichier choisi,
    // avant le dépôt) : chaque envoi écrit jusqu'à `max_size_kb` sur le disque.
    'temporary_uploads_per_minute' => 10,

    'description_max_length' => 2000,

];
