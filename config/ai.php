<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Modèle de génération (LLM)
    |--------------------------------------------------------------------------
    |
    | Changer de fournisseur se fait dans le .env, sans toucher au code métier.
    | Le reste de l'application lit ces valeurs avec config('ai...').
    |
    */

    'llm' => [
        'provider' => env('LLM_PROVIDER'),
        'url' => env('LLM_API_URL'),
        'key' => env('LLM_API_KEY'),
        'model' => env('LLM_MODEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Modèle d'embeddings
    |--------------------------------------------------------------------------
    |
    | "dim" est la taille des vecteurs produits par le modèle : changer de
    | modèle impose de recalculer les embeddings déjà enregistrés.
    |
    */

    'embeddings' => [
        'provider' => env('EMBED_PROVIDER'),
        'url' => env('EMBED_API_URL'),
        'key' => env('EMBED_API_KEY'),
        'model' => env('EMBED_MODEL'),
        'dim' => max(0, (int) env('EMBED_DIM')) ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Recherche (RAG)
    |--------------------------------------------------------------------------
    |
    | "top_k" : nombre de morceaux de documents envoyés au LLM.
    |
    */

    'rag' => [
        'top_k' => max(0, (int) env('RAG_TOP_K')) ?: 5,
    ],

];
