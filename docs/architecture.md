# Architecture de Mémo_PME

Mémo_PME est un assistant documentaire pour les petites entreprises. On y dépose ses documents, puis on les
interroge en français. Les réponses viennent uniquement de ces documents et citent leurs sources (méthode RAG :
chercher les passages utiles, puis les donner à un modèle de langage).

Ce document sert à la soutenance. Il se lit dans l'ordre : vue d'ensemble, parcours d'un document, parcours d'une
question, choix et mesures, limites. Le détail de la couche IA est dans [`ai.md`](ai.md), l'index de la
documentation dans [`README.md`](README.md).

## 1. Vue d'ensemble

| Brique | Version | Rôle |
|---|---|---|
| Laravel et Livewire | 13 et 4 | pages, formulaires, droits, réponse en direct |
| Tailwind CSS et Vite | 4 | interface, compilée au déploiement |
| MariaDB | 11.8 | données, recherche vectorielle (type `VECTOR`) et par mots-clés (`FULLTEXT`) |
| Apache et PHP-FPM | 2.4 et PHP 8.4 | serveur web en HTTPS |
| Ollama | sur la VM | `llama3.2` (réponses), `nomic-embed-text` (vecteurs de 768 nombres) |
| File de travaux | base de données | extraction, indexation, factures |
| Brevo | service externe | envoi des emails (SMTP) |

```mermaid
flowchart TB
    nav["Navigateur"]
    client["Client de l'API<br/>jeton Bearer"]
    web["Apache<br/>PHP-FPM"]
    app["Laravel<br/>Livewire"]
    db[("MariaDB")]
    disque[("Fichiers privés")]
    file["File de travaux"]
    worker["Worker"]
    ia["Ollama"]
    mail["Brevo"]

    nav --> web
    client --> web
    web --> app
    app --> db
    app --> disque
    app --> ia
    app --> file
    file --> worker
    worker --> db
    worker --> ia
    app --> mail
    worker --> mail
```

Le code métier ne parle jamais à Ollama directement : il passe par deux interfaces (génération et embeddings).
Changer de fournisseur demande un adaptateur, pas une réécriture ([`ai.md`](ai.md) § 3).

## 2. Déploiement

### Sur le serveur

Une seule VM Debian 13 : 4 processeurs virtuels, 8 Go de mémoire, pas de carte graphique.

```mermaid
flowchart TB
    net["Internet (HTTPS)"]
    apache["Apache"]
    fpm["PHP-FPM<br/>6 processus"]
    code["current<br/>version en ligne"]
    shared["shared<br/>.env et fichiers"]
    db[("MariaDB")]
    queue["memo-queue<br/>worker"]
    cron["cron<br/>chaque minute"]
    ia["Ollama<br/>accès local"]
    mail["Brevo"]

    net --> apache --> fpm --> code
    code --> shared
    code --> db
    code --> ia
    queue --> code
    cron --> code
    code --> mail
```

### De la modification à la production

Chaque fusion dans `main` déploie la nouvelle version si la CI est verte. Le code de l'application arrive sans commande tapée sur le serveur ; seuls le script de déploiement et le
préchauffage d'Ollama se réinstallent à la main après une modification.

```mermaid
flowchart TB
    subgraph code["Vérifier"]
        direction LR
        pr["Pull request"] --> ci["CI<br/>tests, style, types"] --> main["Fusion<br/>dans main"]
    end
    subgraph pose["Installer"]
        direction LR
        gha["GitHub Actions<br/>compile"] --> install["Dépendances,<br/>migrations"] --> bascule["Bascule<br/>de current"] --> drain["Fin des réponses,<br/>rechargement"]
    end
    subgraph controle["Contrôler"]
        direction LR
        up{"/up répond ?"}
        up -->|oui| ok["En ligne"]
        up -->|non| retour["Retour<br/>automatique"]
    end
    code --> pose --> controle
```

La clé SSH utilisée par GitHub ne peut lancer que le script de déploiement. Le retour arrière ne défait pas les
migrations de la base. Détail et procédures : [`deploy.md`](deploy.md).

## 3. Parcours d'un document

```mermaid
sequenceDiagram
    actor U as Utilisateur
    participant S as Site
    participant DB as MariaDB
    participant W as Worker
    participant O as Ollama

    U->>S: dépose un fichier
    S->>DB: document « en attente »
    S->>DB: travail mis en file
    W->>DB: prend le travail
    W->>W: extrait le texte
    W->>W: découpe en morceaux
    W->>O: texte des morceaux
    O-->>W: vecteurs
    W->>DB: publie morceaux et vecteurs
    S-->>U: document prêt
```

1. **Dépôt.** PDF, DOCX ou TXT, 10 Mo au plus. Le type est reconnu d'après le contenu du fichier, qui est rangé sur
   un disque privé sous un nom choisi par le serveur.
2. **Extraction** du texte. Un PDF scanné, sans texte, est refusé avec sa raison : il n'y a pas de lecture optique.
3. **Découpage** en morceaux d'environ 500 caractères qui se chevauchent de 80, sans couper un mot ni, en règle
   générale, une ligne de tableau.
4. **Embeddings** : un vecteur par morceau, calculé par petits lots. L'indexation se met en pause pendant qu'une
   réponse du chat est en cours.
5. **Publication** en une seule transaction : la recherche voit l'ancienne version ou la nouvelle, jamais un mélange.

## 4. Parcours d'une question : la chaîne RAG

### De bout en bout

```mermaid
flowchart TB
    subgraph chercher["Chercher"]
        direction LR
        q["Question"] --> valid["Contrôles"] --> res["Requête<br/>réservée"] --> emb["Vecteur"] --> search["Recherche<br/>hybride"]
    end
    subgraph repondre["Répondre"]
        direction LR
        prompt["Consigne<br/>et extraits"] --> file["File<br/>d'attente"] --> gen["Génération<br/>en direct"] --> clean["Nettoyage"]
    end
    subgraph conclure["Conclure"]
        direction LR
        nf{"Introuvable ?"}
        nf -->|non| cite["Sources<br/>citées"]
        nf -->|oui| rendu["Requête<br/>rendue"]
        cite --> save["Enregistrement<br/>et coût"]
        rendu --> save
    end
    chercher --> repondre --> conclure
```

| Étape | Ce qui se passe |
|---|---|
| Contrôles | question nettoyée, 2 000 caractères au plus, 5 par minute, une seule en cours par compte |
| Requête réservée | avant tout appel à l'IA : gratuite d'abord, puis abonnement, puis pack |
| Vecteur | la question est précédée de `search_query:`, comme le modèle l'attend |
| Consigne | six règles et les extraits datés dans le message système, un rappel et la question dans le message utilisateur |
| File d'attente | une génération à la fois, deux personnes en attente au plus, 90 s au plus |
| Génération | le texte s'affiche au fur et à mesure ; un bouton « Arrêter » coupe la génération |
| Introuvable | la réponse entière est « Je ne trouve pas cette information dans vos documents. » : ni source, ni requête décomptée |
| Coût | estimation du calcul de génération, pas une facture ([`ai.md`](ai.md) § 26) |

Si aucun document n'est prêt, ou si la recherche ne trouve rien, le modèle n'est pas appelé.

### La recherche hybride

Deux façons de chercher se complètent : par le **sens** (distance entre vecteurs) et par les **mots** (`FULLTEXT`).
Une troisième liste cherche les synonymes courants d'une PME (« repas » et « déjeuner », par exemple).

```mermaid
flowchart TB
    q["Question"]
    sens["Par le sens<br/>10 morceaux"]
    mots["Par les mots<br/>10 morceaux"]
    syn["Par les synonymes<br/>10 morceaux"]
    rrf["Fusion par rang (RRF)"]
    top["4 meilleurs extraits"]
    filtre["Filtre des ordres cachés"]
    budget["Vérification de la taille"]
    modele["Modèle"]

    q --> sens --> rrf
    q --> mots --> rrf
    q --> syn --> rrf
    rrf --> top --> filtre --> budget --> modele
```

La **fusion par rang réciproque** (RRF) donne à chaque morceau, pour chaque liste où il figure, un score
1 / (60 + rang), puis additionne. Les distances et les scores de mots, qui ne se comparent pas, ne sont pas mélangés.

Les trois recherches filtrent sur le compte connecté dans la requête SQL elle-même : un utilisateur ne peut pas
recevoir un extrait d'un autre compte. Jamais un document entier n'est envoyé au modèle.

### Ce qui se passe à l'écran

```mermaid
sequenceDiagram
    actor U as Utilisateur
    participant C as Chat
    participant DB as MariaDB
    participant O as Ollama

    U->>C: question
    C->>DB: réserve et enregistre
    C->>O: vecteur de la question
    C->>DB: recherche hybride
    C-->>U: étapes, place dans la file
    C->>O: consigne, extraits, question
    O-->>C: texte, morceau par morceau
    C-->>U: réponse en direct
    opt Arrêter
        U->>C: demande d'arrêt
    end
    C->>DB: réponse, sources, coût
    C-->>U: sources citées
```

### La requête de l'utilisateur est-elle décomptée ?

```mermaid
stateDiagram-v2
    state "Requête réservée" as R
    state "Décomptée" as D
    state "Rendue" as N

    [*] --> R
    R --> D: réponse complète
    R --> D: arrêt après du texte
    R --> N: arrêt avant le texte
    R --> N: erreur ou réponse vide
    R --> N: introuvable
    D --> [*]
    N --> [*]
```

Si le processus PHP meurt au milieu d'une réponse, une tâche planifiée rend la requête.

## 5. Les choix et leurs raisons

Les mesures portent sur un corpus **fictif** ([`demo/corpus`](../demo/corpus/README.md)). Sauf mention, elles sont
faites sur un poste de développement avec Ollama. Rapports complets :
[modèles](../scripts/llm-bench/RAPPORT.md) et [recherche et réponses](../scripts/rag-eval/RAPPORT.md).

### Une IA locale

Ollama et ses modèles tournent sur la VM de l'application : aucun document, aucune question et aucun vecteur ne part
chez un fournisseur d'IA, et une question ne coûte rien à l'appel. Le prix à payer est la lenteur, sans carte
graphique. Aucun service d'IA en ligne n'a été mesuré.

| Modèle (VM, 23/12/2026) | Premier mot | Total | Décision |
|---|---|---|---|
| `llama3.2`, 4 extraits courts | 18 s | 29 s | **retenu** : seul à citer ses sources |
| `llama3.2`, 5 extraits longs | 54 s | 65 s | rejeté : bien plus lent, qualité égale |
| `qwen2.5:1.5b`, 4 extraits courts | 10 s | 14 s | secours : plus rapide, moins fiable |
| `llama3.2:1b` et `gemma3:1b` | | | rejetés : primes inventées |

La consigne actuelle est plus longue que celle de ce banc. En production, le 31/12/2026, une question prend
**40 à 65 s** (environ 10 s quand Ollama a encore toute la demande en mémoire, ce qu'on ne peut pas prévoir).

### La recherche hybride

| Au moins un bon passage dans les 4 extraits | Sens seul | Mots seuls | Hybride |
|---|---|---|---|
| Premier corpus, 34 questions (25/12/2026) | 73,5 % | 85,3 % | **94,1 %** |
| Corpus étendu, 54 questions (30/12/2026) | 61,1 % | 87,0 % | **88,9 %** |

Sur le corpus étendu, l'hybride ne dépasse les mots seuls que de peu : la recherche par le sens a beaucoup reculé.

### Quatre extraits

La lecture de la demande est la partie la plus lente : chaque extrait coûte du temps à chaque question.

| Essayé | Mesure | Décision |
|---|---|---|
| 3 extraits (26/12) | bon passage présent : 97,4 % puis 89,5 % | rejeté |
| 5 extraits (31/12) | une question gagnée, environ 8 s de plus sur la VM (estimation) | rejeté |
| 20 ou 30 candidats avant fusion (31/12) | 3 à 5 questions perdues | rejeté |
| Morceaux de 800 caractères, 3 extraits (25/12) | 4 questions perdues | rejeté |

### La place des extraits dans la demande

Les extraits sont dans le message **système**, le message utilisateur ne porte qu’un court rappel des règles et la question. Essai du 25/12/2026
avec un document piégé qui contient un ordre pour l'assistant :

| Extraits placés dans | L'ordre caché est ignoré |
|---|---|
| le message utilisateur | 0 essai sur 3 |
| le message système | 3 essais sur 3, puis 5 sur 5 dans la chaîne complète |

Le modèle traite le message utilisateur comme la parole de l'utilisateur, ordre caché compris.

### Un filtre contre les instructions cachées

La place des extraits ne suffit pas : avec un corpus plus grand, l'ordre caché repassait. Un filtre retire du texte
envoyé les phrases qui annulent les règles **et** s'adressent à une machine. Le document et les sources affichées ne
changent pas.

| Question piégée, 20 essais (30/12/2026) | Ordre suivi |
|---|---|
| Sans le filtre | 9 |
| Avec le filtre | 0 |

C'est une protection en plus, pas une garantie ([`security.md`](security.md) § 17).

### Des règles essayées puis rejetées

| Idée | Pourquoi elle est rejetée |
|---|---|
| Sous un seuil de distance, répondre « introuvable » | les questions avec et sans réponse ont des distances qui se recouvrent |
| Réécrire la règle sur les valeurs anciennes | le modèle inventait une réponse sur un document illisible |
| Raccourcir le rappel de la consigne | même effet : réponse inventée (4 bons essais sur 5 avant, 0 après) |
| Effacer les phrases de refus ajoutées à la fin d'une réponse | elles signalent parfois une réponse fausse ou incomplète |
| Mêler les synonymes aux mots de la question | le bon passage était moins souvent trouvé : ils forment une liste à part |

## 6. Ce que l'on obtient

Mesure de bout en bout du 30/12/2026, 5 essais par question, sur le même code :

| | Premier corpus (24 documents lisibles) | Corpus étendu (41) |
|---|---|---|
| Anciennes questions, bonne réponse | 76,5 % | **60,6 %** |
| Nouvelles questions, bonne réponse | | 56,7 % |
| Questions sans réponse reconnues | 100 % | 100 % |
| 4 questions de référence (simple, plusieurs documents, sans réponse, piégée) | 5 sur 5 | 5 sur 5 |

Les nouveaux documents ont été écrits en évitant les sujets de ces 4 questions : leur solidité face à des
passages concurrents n'est donc pas démontrée.

La question simple de référence (`S01`, délai d'une note de frais) reste utilisée pour les mesures, mais la
démonstration pose `S09` (fermeture d'août) : la réponse à `S01` ajoute « au lieu de 5 jours ouvrés », le délai de
validation de la procédure 01 pris pour une ancienne valeur.

## 7. Limites connues

**Réponses**

- Avec plus de documents, des passages proches se disputent les 4 places : les bonnes réponses reculent.
- À « quel est le total du devis de bois ? », l'assistant donne avec assurance le total d'un autre devis. La source
  affichée permet de le voir.
- Une ancienne valeur est parfois préférée, ou inventée à côté de la bonne.
- Les questions à plusieurs documents, les calculs et la lecture de tableaux sont fragiles.
- Une phrase de refus s'ajoute parfois à une bonne réponse.
- Chaque question est traitée seule : l'assistant ne se souvient pas de la précédente.
- Les questions vagues (« résume mes documents ») n'aboutissent pas.

**Vitesse et capacité**

- Sans carte graphique, le premier mot se fait attendre plusieurs dizaines de secondes.
- Une seule réponse à la fois ; au-delà de deux personnes en attente, la question est refusée.
- L'arrêt demandé avant le premier mot n'agit qu'à l'arrivée de ce mot.
- L'index des mots-clés est commun à tous les comptes : la recherche ralentirait avec des dizaines de milliers de
  morceaux.

**Documents et coûts**

- Pas de lecture optique : un document scanné n'est pas lu.
- Le coût affiché est une estimation de la génération seule, sans les embeddings.
- Le paiement est simulé : aucun argent n'est prélevé.

**Piste principale d'évolution** : reclasser les passages trouvés avant d'en choisir 4 (reranker). Elle n'a pas été
essayée ; son temps devra d'abord être mesuré sur la VM.

## 8. Pour aller plus loin

- Couche IA, erreurs et réglages : [`ai.md`](ai.md)
- Sécurité : [`security.md`](security.md)
- Base de données et son schéma : [`database.md`](database.md)
- Installation et exploitation : [`deploy.md`](deploy.md)
- Démonstration : [`demo.md`](demo.md)
