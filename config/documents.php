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

    /*
    |--------------------------------------------------------------------------
    | Extraction du texte (job ExtractDocumentText)
    |--------------------------------------------------------------------------
    |
    | Limites de sécurité : le fichier vient de l'utilisateur. Le délai doit
    | rester inférieur au `retry_after` de la file (config/queue.php), sinon un
    | second worker reprendrait le job pendant qu'il tourne encore.
    |
    */

    'extraction' => [
        'timeout_seconds' => 60,

        // Au-delà, l'extraction échoue (le texte n'est jamais coupé sans le dire).
        'max_text_characters' => 1_000_000,

        // Mémoire maximale pour décompresser les flux d'un PDF (smalot/pdfparser).
        'pdf_decode_memory_bytes' => 64 * 1024 * 1024,

        // Protection contre les archives piégées (petit fichier, énorme une fois décompressé).
        'docx' => [
            'max_entries' => 1000,
            'max_uncompressed_bytes' => 50 * 1024 * 1024,
            'max_document_xml_bytes' => 20 * 1024 * 1024,
            // Taux de compression maximal d'une entrée de plus d'un Mo (un XML normal reste sous 20).
            'max_compression_ratio' => 100,
        ],

        // Aperçu affiché sur la page du document.
        'preview_characters' => 1500,
        'preview_lines' => 15,

        // Clics sur « Réessayer » par minute et par utilisateur.
        'retries_per_minute' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Indexation (jobs StartDocumentIndexing et EmbedDocumentChunks)
    |--------------------------------------------------------------------------
    */

    'indexing' => [
        // Clics sur « Réessayer l'indexation » par minute et par utilisateur.
        'retries_per_minute' => 5,

        // Minutes pendant lesquelles un document extrait mais pas encore indexé est surveillé (wire:poll).
        // Au-delà, la liste affiche « En attente d'indexation » sans se rafraîchir : sans cela, un document
        // jamais pris en charge (ancien document avant `documents:index-pending`) ferait tourner le poll sans fin.
        // Une variable vide (`.env.example`, CI) vaut la valeur par défaut.
        'watch_minutes' => max(1, (int) (env('DOCUMENT_INDEXING_WATCH_MINUTES') ?: 10)),
    ],

];
