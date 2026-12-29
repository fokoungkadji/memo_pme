# Base de données de Mémo_PME

MariaDB 11.7 ou plus (type `VECTOR`). Le schéma est défini par les migrations Laravel
(`database/migrations/`). Le script SQL livrable est `database/sql/memo_pme.sql`.

## Schéma

```mermaid
erDiagram
    users ||--o{ documents : "possède"
    users ||--o{ document_chunks : "propriétaire"
    users ||--o{ document_chunk_drafts : "propriétaire"
    users ||--o{ conversations : "ouvre"
    users |o--o{ ai_requests : "consomme"
    users |o--o{ ai_queue_tickets : "attend son tour"
    users ||--o{ credit_reservations : "réserve une requête"
    users |o--o{ purchases : "achète"
    users ||--o{ subscriptions : "s’abonne"
    purchases |o--o{ subscriptions : "paie"
    users |o--o{ activity_logs : "déclenche"
    users ||--o{ personal_access_tokens : "API"
    documents ||--o{ document_chunks : "découpé en"
    documents ||--o{ document_chunk_drafts : "brouillon d'indexation"
    conversations ||--o{ messages : "contient"
    messages ||--o{ message_sources : "cite"
    message_sources }o--o| document_chunks : "morceau (NULL s'il a disparu)"
    message_sources }o--o| documents : "document (NULL s'il est supprimé)"
    messages ||--o| ai_requests : "suivie par"
    credit_reservations |o--o{ messages : "réponse payée par"
    purchases ||--o| invoices : "facturé par"

    users {
        bigint id PK
        string email UK
        enum role "user, admin"
        bool is_active
        int credits_balance
        int free_requests_left
        enum theme "light, dark, system"
    }
    documents {
        bigint id PK
        bigint user_id FK
        string title
        enum type "txt, pdf, docx"
        bigint size_bytes "nullable"
        longtext extracted_text
        enum extraction_status "pending, processing, completed, failed"
        string extraction_failure "nullable"
        int word_count "nullable"
        date detected_date "nullable, trouvée dans le texte"
        date user_date "nullable, saisie par l'utilisateur"
        enum indexing_status "pending, processing, completed, failed"
        string indexing_failure "nullable, cause seule"
        int indexing_processed "morceaux calculés"
        int indexing_total "nullable"
        uuid indexing_run "nullable, passage en cours"
        timestamp indexed_at "nullable"
    }
    document_chunks {
        bigint id PK
        bigint document_id FK
        bigint user_id FK
        int position
        text content "copie exacte du texte"
        int start_offset "en caractères"
        int end_offset "en caractères"
        string section "nullable"
        text table_header "nullable"
        string embedding_model
        vector embedding "VECTOR(768) + index"
    }
    document_chunk_drafts {
        bigint id PK
        bigint document_id FK
        bigint user_id FK
        uuid run_id "passage d'indexation"
        int position
        text content
        vector embedding "nullable tant que le lot n'est pas calculé"
    }
    conversations {
        bigint id PK
        bigint user_id FK
    }
    messages {
        bigint id PK
        bigint conversation_id FK
        enum role "user, assistant"
        text content
        enum status "completed, interrupted, failed, stopped, not_found (réponse seulement)"
        text error_message "nullable"
        uuid credit_reservation_id FK "nullable"
    }
    message_sources {
        bigint id PK
        bigint message_id FK
        bigint document_chunk_id FK "nullable"
        bigint document_id FK "nullable"
        string document_title
        smallint citation_number "unique avec message_id"
        boolean cited
        int start_offset
        int end_offset
        float score "distance cosinus"
    }
    ai_requests {
        bigint id PK
        bigint user_id FK "nullable"
        bigint message_id FK "nullable"
        string model
        int input_tokens "nullable"
        int output_tokens "nullable"
        bigint estimated_cost_micros "nullable, micro-euros, génération seulement"
        string cost_status "computed, estimated, no_price, no_tokens"
        bigint ai_pricing_id FK "nullable, prix appliqué"
        string status "issue de la réponse"
        int duration_ms "nullable"
        int first_token_ms "nullable"
        smallint invalid_citations
    }
    ai_pricing {
        bigint id PK
        string model "un prix par date d'effet"
        int input_price_micros "micro-euros par million de tokens"
        int output_price_micros "micro-euros par million de tokens"
        timestamp effective_from
    }
    purchases {
        bigint id PK
        bigint user_id FK "nullable"
        enum type "credit_pack, subscription"
        enum status "pending, paid, failed, refunded"
        int amount_cents
    }
    subscriptions {
        bigint id PK
        bigint user_id FK
        bigint purchase_id FK "nullable"
        enum status "active, cancelled, expired"
        int requests_per_period
        int requests_left
        timestamp current_period_ends_at
    }
    invoices {
        bigint id PK
        bigint purchase_id FK "unique : une facture par achat"
        string number UK "MEMO-2026-000001"
        timestamp issued_at
        int subtotal_cents "HT, copie figée"
        int vat_cents "TVA, copie figée"
        int total_cents "TTC, copie figée"
        smallint vat_rate_bp "2000 = 20 %"
        char currency
        json data "copie figée : vendeur, client, ligne, totaux"
        string pdf_path "nullable, disque privé invoices"
        string xml_path "nullable, XML de la facture électronique"
        timestamp xml_failed_at "nullable, échec du XML : le PDF remis est simple"
        tinyint xml_attempts "essais du XML, abandon au maximum"
        timestamp emailed_at "nullable"
        tinyint email_attempts "essais d'envoi ratés, abandon au maximum"
    }
    invoice_sequences {
        smallint year PK
        int last_number
    }
    activity_logs {
        bigint id PK
        bigint user_id FK "nullable"
        string action
        enum subject_type "user, document, invoice, conversation, ai_pricing, nullable"
        bigint subject_id "nullable, sans clé étrangère"
        string subject_label "titre du document visé, nullable"
        enum channel "web, api, nullable"
        string ip_address
    }
```

Tables techniques de Laravel (non dessinées) : `password_reset_tokens`, `sessions`, `cache`,
`cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`.

## File d'attente des questions

`ai_queue_tickets` (migration `create_ai_queue_tickets_table`, sans modèle Eloquent : le service
`App\Ai\Queue\GenerationQueue` l'écrit directement) range les questions envoyées au modèle
dans l'ordre d'arrivée, car Ollama n'en traite qu'une à la fois (`OLLAMA_NUM_PARALLEL=1`).
Un ticket ne contient ni la question ni la réponse : `user_id` (mis à `NULL` si le compte est
supprimé), `created_at`, `heartbeat_at` (signe de vie du processus qui attend ou génère) et
`started_at` (rempli quand c'est son tour) et `streaming_at` (premier morceau de texte reçu : le ticket
expire alors 60 s après son dernier signe de vie, au lieu du délai du modèle). Un ticket sans signe de vie est
supprimé à la prise de place suivante. Le tableau est presque toujours vide.

## Réservation des requêtes

`credit_reservations` (modèle `CreditReservation`, écrit seulement par `App\Services\CreditReservations`) garde une ligne
par question posée : la source de la requête consommée (`free`, `subscription`, `credits`) et son état (`reserved`, puis
`confirmed` ou `refunded`, avec `settled_at`). Clé primaire UUID. Le passage à un état final se fait par un UPDATE
conditionnel (`WHERE status = 'reserved'`) : une requête n'est jamais rendue deux fois. Une seule ligne `reserved` récente
par compte (une question à la fois). Supprimée avec le compte. Ni la question ni la réponse n'y sont écrites.

## Date des documents

`documents.detected_date` est écrite par l'extraction (`App\Support\DocumentDateDetector` lit les 800 premiers caractères
du texte : « 9 mars 2026 », `09/03/2026`, `2026-03-09` ; une date précédée de « à partir du », « jusqu'au »… n'est pas
prise ; une date avant 1990 ou plus d'un an dans le futur est refusée). `documents.user_date` est saisie par l'utilisateur
sur la page du document et n'est jamais écrite par l'extraction. La date retenue (`Document::documentDate()`,
`App\Support\DocumentDate`) : la date saisie, sinon la date trouvée, sinon le jour du dépôt (fuseau d'affichage). Elle
accompagne chaque extrait envoyé au modèle, pour qu'il préfère le document le plus récent.
## Indexation des documents

`documents.indexing_status` (`pending`, `processing`, `completed`, `failed`) suit l'indexation,
indépendante de l'extraction du texte (`extraction_status`) : un document est indexé après une
extraction réussie. `indexing_processed` et `indexing_total` donnent la progression (« 40 / 100
morceaux »), `indexing_failure` la cause d'un échec (jamais de texte libre : le message vient de
`lang/fr/documents.php`), `indexed_at` la date de la dernière indexation réussie.
`indexing_run` est l'identifiant du passage en cours : un job dont le passage n'est plus le
bon (document réindexé, passage échoué) s'arrête sans rien écrire.

`document_chunks` garde pour chaque morceau `content` (copie exacte du texte, pour les
citations), sa place dans le texte (`start_offset` inclus, `end_offset` exclu, en caractères),
`section` et `table_header` (contexte qui n'entre que dans le calcul du vecteur, jamais dans
`content`) et `embedding_model` : si le modèle change, `WHERE embedding_model <> 'nouveau'`
donne les vecteurs à recalculer.

`document_chunk_drafts` est le brouillon d'une indexation en cours : le texte est découpé, les
morceaux y sont écrits sans vecteur, puis chaque lot de morceaux reçoit le sien. Quand tous
les vecteurs sont là, UNE transaction met `document_chunks` à jour depuis le brouillon : un morceau
dont le texte et la place sont identiques garde son identifiant (nouveau vecteur et nouveau contexte
seulement), car les sources des réponses déjà données doivent survivre à une réindexation (la source d'un
morceau remplacé perd seulement son lien, voir « Réponses de l'assistant ») ; un morceau modifié ou en trop est supprimé, un
nouveau est ajouté (`INSERT … SELECT`, vecteurs copiés tels quels). Le brouillon est ensuite effacé. La recherche ne lit jamais le brouillon : un document n'est jamais à moitié indexé,
et un échec au milieu laisse les anciens morceaux en place. Le brouillon disparaît aussi à la
suppression du document ou du compte (clés étrangères en cascade) et à l'échec du passage.

## Réponses de l'assistant (tâche 20.4)

Une question enregistre, dans une même logique (`App\Services\Rag\Answering\AnswerRecorder`) :

- `conversations` (une par fil, titre tiré de la première question) et deux `messages` : la question de
  l'utilisateur, puis la réponse. `messages.status` (`completed`, `interrupted`, `failed`, `stopped`, `not_found`) n'est
  rempli que pour une réponse ; `error_message` est le message français prévu pour l'utilisateur (jamais un
  détail technique) ; `credit_reservation_id` relie la réponse à la requête réservée.
- `message_sources` : tous les extraits envoyés au modèle, numérotés comme dans le prompt (`citation_number`),
  avec `cited` vrai pour ceux que la réponse cite (lecture de `[1]`, `[1][2]`, `[1, 2]`, `[1-3]`, hors blocs de
  code ; un numéro qui ne correspond à aucun extrait est ignoré et compté dans `ai_requests.invalid_citations`).
  Sans citation, les extraits restent enregistrés avec `cited` faux : le chat les montre repliés, « non cités
  par l'assistant ». Aucune ligne n'est écrite pour une réponse sans texte. **Le texte de l'extrait n'est jamais
  copié :** seulement le titre du document au moment de la réponse, le numéro, les positions (`start_offset`
  inclus, `end_offset` exclu, en caractères) et la distance (`score`, plus petit = plus proche).
- `ai_requests` : une ligne par réponse (échecs et arrêts compris) : modèle, tokens lus dans la réponse
  d'Ollama (vides si elle n'est pas allée au bout), durée, délai avant le premier mot, issue (`status`, valeur de
  `AnswerOutcome`) et lien vers le message. Le coût de la génération est un entier en micro-euros (`estimated_cost_micros`), avec son état (`cost_status`) et la ligne de grille appliquée (`ai_pricing_id`) ; l'ancienne colonne décimale `estimated_cost` a été retirée à la tâche 22.5.

Ce qu'il reste d'une source quand son document change (`MessageSource::availability()`) :

| Situation | `document_chunk_id` | `document_id` | Affichage |
|---|---|---|---|
| le morceau existe encore | rempli | rempli | l'extrait, relu dans `document_chunks` |
| le document est supprimé | `NULL` | `NULL` | « Document supprimé » (titre, numéro et positions gardés) |
| une réindexation a remplacé le passage | `NULL` | rempli | « Ce passage a changé depuis la réponse » |

La règle de confidentialité (pourquoi le titre est gardé ici et pas dans le journal) est dans `docs/security.md`
§ 10. Le parcours complet d'une réponse (citations, statuts, règle des crédits) est dans `docs/ai.md` § 17.

## Adresse de facturation (tâche 23.2)

`users.billing_street|billing_postal_code|billing_city|billing_country` (exigées avant un
paiement) et `billing_company_name|billing_siren|billing_vat_number` (client professionnel,
facultatives). `purchases.billing_snapshot` (JSON) fige l'acheteur au paiement ou au
renouvellement ; la facture est construite depuis cette copie, jamais depuis le compte du jour,
et elle est effacée à la suppression du compte. Toutes ces colonnes sont facultatives : les
comptes, achats et factures existants ne sont pas réécrits.

## Suppression en cascade

| Quand on supprime… | …la base supprime aussi | …et conserve |
|---|---|---|
| un document | ses morceaux (`document_chunks`) et son brouillon d'indexation | les messages qui les citaient et leurs sources (`message_sources`) : `document_chunk_id` et `document_id` passent à `NULL`, le titre, le numéro et les positions restent |
| une conversation | ses messages et leurs sources | `ai_requests` (`message_id` à `NULL`) |
| un compte | ses documents, morceaux, conversations, messages, sources, abonnements et réservations de requêtes | `ai_requests` (sans texte), `purchases`, `invoices` et `activity_logs`, avec `user_id` à `NULL` |
| un achat | sa facture | |

Les coûts IA, les achats et les journaux survivent à la suppression d'un compte :
ils sont nécessaires à la comptabilité et à la traçabilité.

`activity_logs.subject_type` et `subject_id` désignent la cible d'une action (compte désactivé
ou supprimé ; document déposé, supprimé ou consulté ; facture téléchargée ; conversation supprimée). `subject_id` n'a
volontairement pas de clé étrangère : la ligne garde le numéro de la cible après sa suppression.
`subject_label` garde le titre d'un document au moment de l'action : le journal le nomme encore
après un renommage ou une suppression (vide pour les autres cibles et les lignes plus anciennes).
`activity_logs.channel` dit d'où vient l'action : `web` (le site), `api` (l'API REST, tâche 17),
vide pour une commande ou une tâche planifiée (et pour les lignes antérieures à la colonne).
`personal_access_tokens` (jetons de l'API, Sanctum) est polymorphe, donc sans clé étrangère :
les jetons d'un compte sont supprimés par le code à la suppression du compte (`User::booted()`).
`documents.size_bytes` (taille du fichier stocké) alimente l'espace disque du tableau de bord.

## Recherche vectorielle

- `document_chunks.embedding` est un `VECTOR(768)` (modèle `nomic-embed-text`), `NOT NULL` :
  un morceau n'est enregistré qu'avec son embedding (le brouillon, lui, accepte `NULL`).
- Le vecteur est écrit par une requête paramétrée : `VEC_FromText(?)` avec le tableau JSON en
  valeur liée. Relire un vecteur : `SELECT VEC_ToText(embedding) …`. MariaDB garde des flottants
  sur 32 bits : comparer avec une tolérance d'environ 1e-6.
- `nomic-embed-text` attend un préfixe de tâche : `search_document:` devant chaque morceau indexé
  (`ai.embeddings.document_prefix`) et `search_query:` devant chaque question
  (`ai.embeddings.query_prefix`, à utiliser par la recherche).
- Il est indexé (`VECTOR INDEX`, M=6, distance cosinus), mais la recherche de l'application ne s'en sert pas
  (`App\Services\Rag\VectorSearch`, `IGNORE INDEX`) : l'index est commun à tous les utilisateurs, et MariaDB, quand
  il l'utilise avec un filtre `user_id`, rend de moins bons voisins et parfois moins de résultats que demandé. La
  recherche est exacte, sur les seuls morceaux du compte (mesures : `scripts/vector-bench/RAPPORT.md`).
- `document_chunks.user_id` recopie le propriétaire du document : la recherche filtre sur
  ce champ pour qu'un utilisateur n'interroge que ses propres documents. Une clé étrangère
  composite (`document_id`, `user_id`) vers `documents` garantit que les deux restent identiques.
- Écrire `VEC_FromText(?)` dans une distance fait relire le JSON pour chaque ligne : la recherche place le vecteur
  dans une variable de session (`SET @v = VEC_FromText(?)`) puis calcule `VEC_DISTANCE_COSINE(embedding, @v)`.
- Index `FULLTEXT` sur `document_chunks.content` (`document_chunks_content_fulltext`, tâche 20.2) pour la recherche par
  mots-clés (`App\Services\Rag\KeywordSearch`). Réglages du serveur laissés par défaut (mots de 3 caractères au moins,
  mots vides anglais) ; les mots vides français sont retirés en PHP (`KeywordQuery`) ; l'interclassement de la colonne
  (`utf8mb4_unicode_ci`) ignore accents et majuscules. Comme l'index vectoriel, il est commun à tous les comptes : la
  requête filtre `user_id` sur le morceau et sur le document. InnoDB ne voit dans cet index que les lignes validées : les
  tests qui s'en servent utilisent `DatabaseTruncation`.
- La dimension vient de `EMBED_DIM` (`config('ai.embeddings.dim')`). Changer de modèle
  d'embeddings oblige à modifier la colonne et à recalculer tous les embeddings.

## Régénérer le script SQL

À refaire après chaque changement de migration. La base `test_memo_pme` est jetable
(ne jamais utiliser `memo_pme`).

```bash
DB_DATABASE=test_memo_pme EMBED_DIM=768 php artisan migrate:fresh --force
{
  echo "CREATE DATABASE IF NOT EXISTS \`memo_pme\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
  echo "USE \`memo_pme\`;"
  mariadb-dump -h 127.0.0.1 -u UTILISATEUR -p --no-data --skip-comments --skip-add-drop-table --no-tablespaces test_memo_pme
  mariadb-dump -h 127.0.0.1 -u UTILISATEUR -p --no-create-info --skip-comments --no-tablespaces --compact test_memo_pme migrations
} > database/sql/memo_pme.sql
```

`-h 127.0.0.1` : le compte de l'application peut n'exister que pour la connexion TCP
(celle de Laravel), pas pour le socket local. L'en-tête du script et le commentaire
avant les migrations sont écrits à la main : les remettre après la régénération.

Charger le script : `mariadb -u UTILISATEUR -p < database/sql/memo_pme.sql`
(ou, sans le script, `EMBED_DIM=768 php artisan migrate`).
