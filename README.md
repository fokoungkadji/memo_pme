# Mémo_PME

Assistant documentaire pour les petites entreprises : on dépose ses documents (PDF, DOCX, TXT), puis on les
interroge en français. Les réponses viennent uniquement de ces documents, avec leurs sources. Le modèle d'IA
tourne en local avec Ollama : aucun document n'est envoyé à un service d'IA extérieur.

**Démonstration en ligne** : <https://bezout.fokoung-kadji.13h37.io/>

Projet web de 2ᵉ année (EPITA). Application Laravel 13 et Livewire 4, base MariaDB (type `VECTOR`),
interface Tailwind CSS 4.

## Sommaire

- [Prérequis](#prérequis)
- [Installation locale](#installation-locale)
- [Lancer l'application](#lancer-lapplication)
- [Utiliser l'application en local](#utiliser-lapplication-en-local)
- [Tests et contrôles de qualité](#tests-et-contrôles-de-qualité)
- [Mise en production](#mise-en-production)
- [Documentation](#documentation)

## Prérequis

Les commandes ci-dessous sont écrites pour Linux (Bash). Versions testées au 31/12/2026 :

| Logiciel | Minimum | Testé en local | En production |
|---|---|---|---|
| PHP | 8.4.1 | 8.5.14 | 8.4.29 |
| Composer | 2 | 2.11.4 | 2.8.8 |
| Node.js (avec npm) | 22.12 | 26.15.1 | 24 (compilation dans GitHub Actions) |
| MariaDB | 11.7 (type `VECTOR`) | 13.1.2 | 11.8.10 |
| Ollama | 0.40 (version testée) | 0.40.24 | 0.40.25 |

La CI lance les tests avec PHP 8.4 et 8.5, sur MariaDB 11.8. MySQL et SQLite ne conviennent pas.

**Extensions PHP** : `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `iconv`, `mbstring`, `openssl`,
`pdo_mysql`, `tokenizer`, `xml`, `xmlreader`, `zip`. `pcntl` et `posix` permettent au worker de respecter son
délai. `php -m` affiche les extensions actives.

**Modèles Ollama** (environ 2,3 Go à télécharger) :

```bash
ollama pull llama3.2
ollama pull nomic-embed-text
```

`llama3.2` rédige les réponses, `nomic-embed-text` calcule les vecteurs de recherche (768 dimensions). Ollama
doit répondre sur `http://localhost:11434`.

## Installation locale

### 1. Récupérer le code et les dépendances

```bash
git clone https://github.com/fokoungkadji/memo_pme.git
cd memo_pme
composer install
npm ci
```

### 2. Créer les bases de données

Ouvrir MariaDB avec un compte administrateur (souvent `sudo mariadb`), puis, après avoir remplacé
`choisir-un-mot-de-passe` :

```sql
CREATE DATABASE memo_pme CHARACTER SET utf8mb4;
CREATE DATABASE test_memo_pme CHARACTER SET utf8mb4;
CREATE USER 'memo_user'@'localhost' IDENTIFIED BY 'choisir-un-mot-de-passe';
CREATE USER 'memo_user'@'127.0.0.1' IDENTIFIED BY 'choisir-un-mot-de-passe';
GRANT ALL PRIVILEGES ON memo_pme.* TO 'memo_user'@'localhost';
GRANT ALL PRIVILEGES ON memo_pme.* TO 'memo_user'@'127.0.0.1';
GRANT ALL PRIVILEGES ON test_memo_pme.* TO 'memo_user'@'localhost';
GRANT ALL PRIVILEGES ON test_memo_pme.* TO 'memo_user'@'127.0.0.1';
```

`test_memo_pme` est **vidée à chaque lancement des tests** : ne jamais y mettre de données à garder.

### 3. Configurer l'environnement

```bash
cp .env.example .env
php artisan key:generate
```

Toutes les variables sont décrites dans [`.env.example`](.env.example). Dans `.env`, il suffit de renseigner :

| Variable | Valeur en local |
|---|---|
| `DB_PASSWORD` | le mot de passe choisi à l'étape 2 |
| `LLM_PROVIDER` | `ollama` |
| `LLM_API_URL` | `http://localhost:11434` |
| `LLM_MODEL` | `llama3.2` |
| `EMBED_PROVIDER` | `ollama` |
| `EMBED_API_URL` | `http://localhost:11434` |
| `EMBED_MODEL` | `nomic-embed-text` |
| `EMBED_DIM` | `768` |

Si MariaDB n'écoute pas sur `127.0.0.1:3306`, adapter aussi `DB_HOST` et `DB_PORT`.

Les lignes `LLM_*` et `EMBED_*` existent déjà, vides : les compléter. `LLM_API_KEY` et `EMBED_API_KEY` restent
vides avec Ollama. **`EMBED_DIM` doit être rempli avant l'étape 4** : il fixe la taille de la colonne des
vecteurs.

En local, `MAIL_MAILER=log` : aucun email ne part, les messages et leurs liens (validation d'adresse, mot de
passe oublié) sont écrits dans `storage/logs/laravel.log`.

### 4. Créer les tables et compiler l'interface

```bash
php artisan migrate
php artisan db:seed
npm run build
```

`db:seed` crée un compte de développement, à adresse déjà validée :

- adresse : `test@example.com`
- mot de passe : `password`

Ce compte sert au développement seulement. Ne jamais lancer `db:seed` sur un serveur public.

### 5. Vérifier la couche IA

```bash
php artisan ai:check
```

La commande doit se terminer par « Tout est en ordre. », chaque contrôle commençant par `OK` ou `INFO` (`KO` ou
`ATTN` demandent une correction). La première mesure charge le modèle et peut être longue.

## Lancer l'application

Il faut trois terminaux, tous dans le dossier du projet.

**Terminal 1, le serveur web.** PHP limite par défaut les envois à 2 Mo, et un serveur à un seul processus se
bloque pendant une réponse de l'assistant ; les deux réglages ci-dessous l'évitent.

```bash
mkdir -p storage/app/private/php-ini
printf 'upload_max_filesize=12M\npost_max_size=13M\nmemory_limit=256M\n' > storage/app/private/php-ini/memo.ini
PHP_INI_SCAN_DIR=":$PWD/storage/app/private/php-ini" PHP_CLI_SERVER_WORKERS=6 php artisan serve
```

**Terminal 2, le worker** (lecture des documents, indexation, factures). Sans lui, les documents restent « en
attente ». Le relancer après une modification du code.

```bash
php -d memory_limit=512M artisan queue:work --timeout=60 --tries=1
```

**Terminal 3, les tâches planifiées** (rattrapages, abonnements, nettoyage) :

```bash
php artisan schedule:work
```

L'application répond sur <http://localhost:8000>. Si le port est pris, ajouter `--port=8001` au serveur et
mettre `APP_URL=http://localhost:8001` dans `.env` (les liens des emails en dépendent).

Pour travailler sur l'interface, `npm run dev` (dans un quatrième terminal) recompile à chaque modification.

## Utiliser l'application en local

Se connecter avec le compte du seeder, déposer un document dans « Documents », attendre qu'il soit prêt, puis
poser une question dans « Assistant ». Sans carte graphique, une réponse peut prendre plusieurs dizaines de
secondes.

**Documents d'exemple (facultatif).** Le dépôt contient un [corpus d'une entreprise fictive](demo/corpus/README.md).
Avec le worker lancé, cette commande le dépose dans le compte numéro 1 (celui du seeder, sur une base neuve) :

```bash
php artisan demo:import-corpus 1
```

Elle demande une confirmation. La limite de 20 dépôts par heure s'applique : il faut la relancer l'heure
suivante, deux fois, pour déposer les 42 fichiers. Le courrier scanné ne peut pas être lu : c'est attendu.

**Administration (facultatif).** Pour donner le rôle administrateur au compte du seeder. Si vous voulez le corpus,
terminez d'abord ses trois dépôts : un compte administrateur est refusé par `demo:import-corpus`, et aucune
commande ne retire le rôle.

```bash
php artisan memo:make-admin test@example.com
```

## Tests et contrôles de qualité

Les trois mêmes contrôles que la CI :

```bash
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=512M
php artisan test --fail-on-skipped
```

Les tests utilisent la base `test_memo_pme` et les identifiants du `.env`. Ils n'appellent jamais de vraie IA.
`vendor/bin/pint` (sans `--test`) corrige le style. La CI vérifie aussi les dépendances
(`composer audit` et `npm audit --audit-level=high`).

## Mise en production

Voir [`docs/deploy.md`](docs/deploy.md) : installation du serveur, déploiement continu, retour arrière,
sauvegardes et dépannage. Chaque fusion dans `main` dont la CI est verte est déployée automatiquement.

## Documentation

Pour se servir de l’application : le [guide utilisateur](docs/guide-utilisateur.md). Pour la gérer : le
[guide administrateur](docs/guide-administrateur.md).

[`docs/README.md`](docs/README.md) présente tous les documents et l'ordre de lecture : architecture et chaîne
RAG, couche IA, sécurité, base de données, API, facturation électronique.
