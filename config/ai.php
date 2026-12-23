<?php

/*
 * Lecture des nombres du .env : une valeur absente, illisible ou hors bornes
 * donne la valeur par défaut (décidée à la tâche 18.1, voir scripts/llm-bench/RAPPORT.md).
 */
$positiveInt = static fn (string $variable, int $default): int => max(0, (int) env($variable)) ?: $default;

/*
 * keep_alive : null = rien n'est envoyé, le serveur Ollama décide (sur la VM :
 * OLLAMA_KEEP_ALIVE=-1 et le préchauffage, seule source de vérité). Une valeur
 * ("10m", "-1", "0"…) ne sert qu'à forcer un autre comportement depuis le .env.
 */
$keepAlive = static function (string $variable): ?string {
    $value = (string) env($variable);

    return $value === '' ? null : $value;
};

$temperature = env('LLM_TEMPERATURE');

return [

    /*
    |--------------------------------------------------------------------------
    | Modèle de génération (LLM)
    |--------------------------------------------------------------------------
    |
    | Changer de fournisseur se fait dans le .env, sans toucher au code métier.
    | Le reste de l'application lit ces valeurs avec config('ai...').
    | "url" est l'adresse de base du serveur, sans /v1 ni /api
    | (par exemple http://localhost:11434 pour Ollama).
    |
    | "timeout" (secondes) : la réponse doit arriver avant que le navigateur
    | abandonne (180 s, resources/js/app.js) ; le pire cas mesuré est de 64 s.
    |
    */

    'llm' => [
        'provider' => env('LLM_PROVIDER'),
        'url' => env('LLM_API_URL'),
        'key' => env('LLM_API_KEY'),
        'model' => env('LLM_MODEL'),
        'temperature' => is_numeric($temperature) && $temperature >= 0 && $temperature <= 2 ? (float) $temperature : 0.2,
        'max_tokens' => $positiveInt('LLM_MAX_TOKENS', 300),
        'connect_timeout' => $positiveInt('LLM_CONNECT_TIMEOUT', 10),
        'timeout' => $positiveInt('LLM_TIMEOUT', 150),
        'keep_alive' => $keepAlive('LLM_KEEP_ALIVE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Modèle d'embeddings
    |--------------------------------------------------------------------------
    |
    | "dim" est la taille des vecteurs produits par le modèle : elle doit être
    | celle de la colonne VECTOR de document_chunks, et changer de modèle impose
    | de recalculer les embeddings déjà enregistrés.
    | "batch_size" : nombre de textes envoyés en une seule requête.
    |
    */

    'embeddings' => [
        'provider' => env('EMBED_PROVIDER'),
        'url' => env('EMBED_API_URL'),
        'key' => env('EMBED_API_KEY'),
        'model' => env('EMBED_MODEL'),
        'dim' => max(0, (int) env('EMBED_DIM')) ?: null,
        'connect_timeout' => $positiveInt('EMBED_CONNECT_TIMEOUT', 10),
        'timeout' => $positiveInt('EMBED_TIMEOUT', 60),
        'keep_alive' => $keepAlive('EMBED_KEEP_ALIVE'),
        'batch_size' => $positiveInt('EMBED_BATCH_SIZE', 16),
    ],

    /*
    |--------------------------------------------------------------------------
    | Recherche (RAG)
    |--------------------------------------------------------------------------
    |
    | "top_k" : nombre de morceaux de documents envoyés au LLM.
    | "chunk_characters" : taille visée d'un morceau (découpage, tâche 19).
    |
    */

    'rag' => [
        'top_k' => $positiveInt('RAG_TOP_K', 4),
        'chunk_characters' => $positiveInt('RAG_CHUNK_CHARACTERS', 500),
    ],

];
