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

/*
 * Préfixes de tâche de nomic-embed-text : le modèle attend « search_document: » devant
 * les textes indexés et « search_query: » devant les questions (fiche du modèle,
 * Nomic). Variable absente = valeur par défaut ; variable présente mais vide = aucun
 * préfixe (autre modèle). Écrire le préfixe sans espace final : l'espace est ajouté.
 */
$taskPrefix = static function (string $variable, string $default): string {
    $value = env($variable);

    return $value === null ? $default : trim((string) $value);
};

// Pause de l'indexation pendant les questions du chat : active sauf si RAG_INDEX_PAUSE vaut « false » (ou 0, off, no).
$indexPauseSetting = env('RAG_INDEX_PAUSE');
$indexPauseEnabled = $indexPauseSetting === null || $indexPauseSetting === ''
    || filter_var($indexPauseSetting, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;

$temperature = env('LLM_TEMPERATURE');
$chunkCharacters = $positiveInt('RAG_CHUNK_CHARACTERS', 500);
// Seul le chevauchement accepte 0 (aucun chevauchement) ; une valeur absente ou illisible donne 80.
$chunkOverlapSetting = env('RAG_CHUNK_OVERLAP');
$chunkOverlap = is_numeric($chunkOverlapSetting) && (int) $chunkOverlapSetting >= 0 ? (int) $chunkOverlapSetting : 80;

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
    | "retry" : nouvelles tentatives, seulement pour les erreurs passagères qui arrivent
    | AVANT le premier octet de la réponse (connexion refusée, 429, 503) ; "max_attempts"
    | compte tous les appels (1 = aucune nouvelle tentative), l'attente double à chaque
    | essai (base_delay_ms, plafonnée par max_delay_ms). Jamais après un délai de
    | génération dépassé, une réponse invalide ou le début d'un flux.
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
        'retry' => [
            'max_attempts' => $positiveInt('LLM_RETRY_MAX_ATTEMPTS', 2),
            'base_delay_ms' => $positiveInt('LLM_RETRY_BASE_DELAY_MS', 500),
            'max_delay_ms' => $positiveInt('LLM_RETRY_MAX_DELAY_MS', 2000),
        ],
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
    | "document_prefix" et "query_prefix" : préfixes de tâche de nomic-embed-text,
    | devant chaque morceau indexé et devant chaque question (vides : aucun préfixe).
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
        'document_prefix' => $taskPrefix('EMBED_DOCUMENT_PREFIX', 'search_document:'),
        // Pour la recherche (tâche 20) : à placer devant la question avant son embedding.
        'query_prefix' => $taskPrefix('EMBED_QUERY_PREFIX', 'search_query:'),
        'retry' => [
            'max_attempts' => $positiveInt('EMBED_RETRY_MAX_ATTEMPTS', 3),
            'base_delay_ms' => $positiveInt('EMBED_RETRY_BASE_DELAY_MS', 300),
            'max_delay_ms' => $positiveInt('EMBED_RETRY_MAX_DELAY_MS', 2000),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Disjoncteur
    |--------------------------------------------------------------------------
    |
    | Après "failure_threshold" pannes consécutives du serveur d'IA (connexion
    | refusée, erreur 5xx), plus aucun appel pendant "open_seconds" : la réponse
    | « indisponible » est immédiate au lieu d'attendre un nouvel échec.
    |
    */

    'circuit' => [
        'failure_threshold' => $positiveInt('AI_CIRCUIT_FAILURES', 3),
        'open_seconds' => $positiveInt('AI_CIRCUIT_OPEN_SECONDS', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | File d'attente des questions
    |--------------------------------------------------------------------------
    |
    | Ollama traite une question à la fois (OLLAMA_NUM_PARALLEL=1). La file
    | (App\Ai\Queue\GenerationQueue) les sert dans l'ordre. Chaque personne qui
    | attend occupe un processus PHP-FPM (6 sur la VM) : "max_waiting" (questions
    | qui attendent derrière celle en cours) doit laisser au moins 3 processus
    | libres pour le reste du site. "max_wait_seconds" : au-delà, la question est
    | refusée. "poll_ms" et "stale_seconds" : réglages internes (tests).
    |
    */

    'queue' => [
        'max_waiting' => $positiveInt('AI_QUEUE_MAX_WAITING', 2),
        'max_wait_seconds' => $positiveInt('AI_QUEUE_MAX_WAIT_SECONDS', 90),
        'poll_ms' => 1000,
        'stale_seconds' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Recherche (RAG)
    |--------------------------------------------------------------------------
    |
    | "top_k" : nombre de morceaux de documents envoyés au LLM.
    | "chunk_characters" : taille visée d'un morceau (découpage, tâche 19).
    | "chunk_max_characters" : taille maximale stricte (le double de la taille visée par défaut).
    | "chunk_overlap_characters" : chevauchement de deux morceaux voisins (80 par défaut).
    | Les deux dernières sont facultatives ; une valeur incohérente est corrigée par TextChunker.
    | "index_chunks_per_job" : morceaux dont l'embedding est calculé par job (indexation, tâche 19.2) ;
    | un lot court laisse la place aux autres jobs du worker et fait avancer la progression.
    | "index_queue" : file des jobs d'indexation. Sur la VM, le worker doit lire cette file
    | (--queue=default,indexing) AVANT que RAG_INDEX_QUEUE ne la nomme, voir docs/deploy.md.
    | "index_job_timeout" : délai d'un lot en secondes (sous le --timeout du worker et le retry_after).
    |
    */

    'rag' => [
        'top_k' => $positiveInt('RAG_TOP_K', 4),
        'chunk_characters' => $chunkCharacters,
        'chunk_max_characters' => $positiveInt('RAG_CHUNK_MAX_CHARACTERS', 2 * $chunkCharacters),
        'chunk_overlap_characters' => $chunkOverlap,
        'index_chunks_per_job' => $positiveInt('RAG_INDEX_CHUNKS_PER_JOB', 4),
        'index_queue' => (string) (env('RAG_INDEX_QUEUE') ?: 'default'),
        'index_job_timeout' => 55,
        'index_pause' => [
            'enabled' => $indexPauseEnabled,
            // Bornée à 2 min : la récupération des indexations bloquées compte sur un signe de vie à chaque reprise.
            'delay_seconds' => min($positiveInt('RAG_INDEX_PAUSE_DELAY_SECONDS', 10), 120),
            // Bornée à 30 min : le job d'indexation expire au bout d'une heure (retryUntil).
            'max_seconds' => min($positiveInt('RAG_INDEX_PAUSE_MAX_SECONDS', 600), 1800),
        ],
    ],

];
