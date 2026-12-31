<?php

use App\Ai\AiEnvReader;

/*
 * Lecture des nombres et des booléens du .env : une valeur absente ou vide donne la valeur par
 * défaut (mesures : scripts/llm-bench/RAPPORT.md). Une valeur mal écrite ou
 * hors bornes la donne aussi, et elle est listée dans `ignored_variables` (ai:check l'affiche).
 */
$env = new AiEnvReader(static fn (string $variable): mixed => env($variable));

/*
 * keep_alive : null = rien n'est envoyé, le serveur Ollama décide (sur la VM :
 * OLLAMA_KEEP_ALIVE=-1 et le préchauffage, seule source de vérité). Une valeur
 * ("10m", "-1", "0"…) ne sert qu'à forcer un autre comportement depuis le .env ;
 * AiConfiguration refuse une valeur qu'Ollama ne comprendrait pas.
 */
$keepAlive = static function (string $variable): ?string {
    $value = trim((string) env($variable));

    return $value === '' ? null : $value;
};

/*
 * Préfixes de tâche de nomic-embed-text : le modèle attend « search_document: » devant
 * les textes indexés et « search_query: » devant les questions (fiche du modèle,
 * Nomic). Variable absente = valeur par défaut ; variable présente mais vide = aucun
 * préfixe (autre modèle). Écrire le préfixe sans espace final : l'espace est ajouté.
 */
$taskPrefix = static function (string $variable, string $default): string {
    $value = env($variable);

    return $value === null ? $default : trim((string) $value);
};

$chunkCharacters = $env->integer('RAG_CHUNK_CHARACTERS', 500, 50, 5000);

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
    | "timeout" (secondes) : durée d'un appel au modèle. Le navigateur abandonne après
    | 450 s sur la page du chat (file d'attente comprise) et 180 s ailleurs
    | (resources/js/app.js). Réponses entières mesurées sur la VM le 26/12/2026 : 29 à 52 s
    | (docs/ai.md § 22).
    |
    */

    'llm' => [
        'provider' => env('LLM_PROVIDER'),
        'url' => env('LLM_API_URL'),
        'key' => env('LLM_API_KEY'),
        'model' => env('LLM_MODEL'),
        'temperature' => $env->decimal('LLM_TEMPERATURE', 0.2, 0, 2),
        // 4096 : contexte du modèle sur la VM (num_ctx).
        'max_tokens' => $env->integer('LLM_MAX_TOKENS', 300, 1, 4096),
        // Taille du contexte (num_ctx) envoyée à chaque génération ET utilisée pour le budget du
        // prompt (RagPromptBuilder) : prompt + réponse doivent y tenir, sinon Ollama coupe le début
        // (la consigne) sans prévenir. Le préchauffage de la VM charge le modèle avec la même valeur.
        'context_tokens' => $env->integer('LLM_CONTEXT_TOKENS', 4096, 1024, 131072),
        'connect_timeout' => $env->integer('LLM_CONNECT_TIMEOUT', 10, 1, 60),
        // 170 s au plus. Attente dans la file (90 s par défaut) et génération restent ainsi sous les 450 s de la page du chat.
        'timeout' => $env->integer('LLM_TIMEOUT', 150, 1, 170),
        'keep_alive' => $keepAlive('LLM_KEEP_ALIVE'),
        'retry' => [
            'max_attempts' => $env->integer('LLM_RETRY_MAX_ATTEMPTS', 2, 1, 5),
            'base_delay_ms' => $env->integer('LLM_RETRY_BASE_DELAY_MS', 500, 1, 10000),
            'max_delay_ms' => $env->integer('LLM_RETRY_MAX_DELAY_MS', 2000, 1, 30000),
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
        // 16383 : taille maximale du type VECTOR de MariaDB. Mal écrite ou hors bornes : null, refusé par AiConfiguration.
        'dim' => $env->nullableInteger('EMBED_DIM', 1, 16383),
        'connect_timeout' => $env->integer('EMBED_CONNECT_TIMEOUT', 10, 1, 60),
        'timeout' => $env->integer('EMBED_TIMEOUT', 60, 1, 300),
        'keep_alive' => $keepAlive('EMBED_KEEP_ALIVE'),
        'batch_size' => $env->integer('EMBED_BATCH_SIZE', 16, 1, 256),
        'document_prefix' => $taskPrefix('EMBED_DOCUMENT_PREFIX', 'search_document:'),
        // Placé devant la question avant son embedding (QuestionEmbedder).
        'query_prefix' => $taskPrefix('EMBED_QUERY_PREFIX', 'search_query:'),
        'retry' => [
            'max_attempts' => $env->integer('EMBED_RETRY_MAX_ATTEMPTS', 3, 1, 5),
            'base_delay_ms' => $env->integer('EMBED_RETRY_BASE_DELAY_MS', 300, 1, 10000),
            'max_delay_ms' => $env->integer('EMBED_RETRY_MAX_DELAY_MS', 2000, 1, 30000),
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
        'failure_threshold' => $env->integer('AI_CIRCUIT_FAILURES', 3, 1, 20),
        'open_seconds' => $env->integer('AI_CIRCUIT_OPEN_SECONDS', 15, 1, 600),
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
        'max_waiting' => $env->integer('AI_QUEUE_MAX_WAITING', 2, 1, 10),
        'max_wait_seconds' => $env->integer('AI_QUEUE_MAX_WAIT_SECONDS', 90, 1, 170),
        'poll_ms' => 1000,
        'stale_seconds' => 10,
        // Ticket d'une question qui reçoit déjà du texte : perdu 60 s après le dernier morceau
        // (un processus tué ne bloque pas la file de tous jusqu'au délai du modèle).
        'streaming_stale_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Questions posées à l'assistant
    |--------------------------------------------------------------------------
    |
    | "max_characters" : longueur maximale d'une question, comptée après nettoyage.
    | "per_minute" : questions par utilisateur et par minute (en plus de la file
    | d'attente et d'une seule question en cours par compte).
    |
    */

    'questions' => [
        'max_characters' => $env->integer('AI_QUESTION_MAX_CHARACTERS', 2000, 100, 10000),
        'per_minute' => $env->integer('AI_QUESTIONS_PER_MINUTE', 5, 1, 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Recherche (RAG)
    |--------------------------------------------------------------------------
    |
    | "top_k" : nombre de morceaux de documents envoyés au LLM.
    | "chunk_characters" : taille visée d'un morceau (découpage, docs/ai.md § 9).
    | "chunk_max_characters" : taille maximale stricte (le double de la taille visée par défaut).
    | "chunk_overlap_characters" : chevauchement de deux morceaux voisins (80 par défaut).
    | Les deux dernières sont facultatives ; une valeur incohérente est corrigée par TextChunker.
    | "index_chunks_per_job" : morceaux dont l'embedding est calculé par job (indexation, docs/ai.md § 10) ;
    | un lot court laisse la place aux autres jobs du worker et fait avancer la progression.
    | "index_queue" : file des jobs d'indexation. Sur la VM, le worker doit lire cette file
    | (--queue=default,indexing) AVANT que RAG_INDEX_QUEUE ne la nomme, voir docs/deploy.md.
    | "index_job_timeout" : délai d'un lot en secondes (sous le --timeout du worker et le retry_after).
    |
    */

    'rag' => [
        'top_k' => $env->integer('RAG_TOP_K', 4, 1, 20),
        'chunk_characters' => $chunkCharacters,
        'chunk_max_characters' => $env->integer('RAG_CHUNK_MAX_CHARACTERS', 2 * $chunkCharacters, 50, 10000),
        // Seul le chevauchement accepte 0 (aucun chevauchement).
        'chunk_overlap_characters' => $env->integer('RAG_CHUNK_OVERLAP', 80, 0, 2000),
        // 32 au plus : un lot doit finir en 55 s, même pendant une génération du chat.
        'index_chunks_per_job' => $env->integer('RAG_INDEX_CHUNKS_PER_JOB', 4, 1, 32),
        'index_queue' => (string) (env('RAG_INDEX_QUEUE') ?: 'default'),
        'index_job_timeout' => 55,
        'index_pause' => [
            // Active sauf si RAG_INDEX_PAUSE vaut « false » (ou 0, off, no).
            'enabled' => $env->boolean('RAG_INDEX_PAUSE', true),
            // Bornée à 2 min : la récupération des indexations bloquées compte sur un signe de vie à chaque reprise.
            'delay_seconds' => $env->integer('RAG_INDEX_PAUSE_DELAY_SECONDS', 10, 1, 120),
            // Bornée à 30 min : le job d'indexation expire au bout d'une heure (retryUntil).
            'max_seconds' => $env->integer('RAG_INDEX_PAUSE_MAX_SECONDS', 600, 1, 1800),
        ],
        // Recherche hybride (docs/ai.md § 15) : N candidats par le sens et N par les mots-clés,
        // fusionnés par RRF (score = Σ poids / (k + rang)). Un poids à 0 coupe une recherche.
        'hybrid' => [
            'candidates' => $env->integer('RAG_HYBRID_CANDIDATES', 10, 1, 50),
            'rrf_k' => $env->integer('RAG_RRF_K', 60, 1, 1000),
            'vector_weight' => $env->decimal('RAG_HYBRID_VECTOR_WEIGHT', 1.0, 0, 10),
            'keyword_weight' => $env->decimal('RAG_HYBRID_KEYWORD_WEIGHT', 1.0, 0, 10),
        ],
        // Synonymes généraux (SynonymLexicon, docs/ai.md § 19) : une troisième liste de la fusion RRF,
        // cherchée par les seuls équivalents des termes de la question, avec son propre poids.
        // Actifs sauf si RAG_SYNONYMS vaut « false ».
        'synonyms' => [
            'enabled' => $env->boolean('RAG_SYNONYMS', true),
            'weight' => $env->decimal('RAG_SYNONYMS_WEIGHT', 1.0, 0, 10),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Variables ignorées
    |--------------------------------------------------------------------------
    |
    | Variables du .env mal écrites ou hors bornes, remplacées par leur valeur par
    | défaut : nom, valeur utilisée, valeurs acceptées (jamais la valeur écrite).
    | Affichées par php artisan ai:check, --quick compris.
    |
    */

    'ignored_variables' => $env->ignored(),

];
