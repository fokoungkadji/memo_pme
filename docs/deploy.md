# Déploiement de Mémo_PME

Ce document explique comment l'application est installée sur la VM de production, comment chaque
modification de `main` y arrive automatiquement, et comment revenir en arrière. Il ne contient aucun
secret : les valeurs sont dans le `.env` du serveur et dans les secrets GitHub. Dans les exemples,
`memo.example.org` désigne l'adresse du site et `memo-vm` un alias SSH vers le serveur (compte root).

- Serveur : une VM Debian 13 (4 vCPU, 8 Go de RAM, sans GPU) avec 2 Go de swap.
- Versions relevées le 31/12/2026 : Apache 2.4.72, PHP 8.4.29 (PHP-FPM), MariaDB 11.8.10, Ollama 0.40.25,
  Composer 2.8.8. Node n'est pas installé : le front est compilé dans GitHub Actions.

## 1. Architecture sur le serveur

```
/var/www/memo_pme/
├── current -> releases/20261222210500-a1b2c3d   lien vers la version en ligne
├── releases/                                    les 5 dernières versions
│   └── 20261222210500-a1b2c3d/
│       ├── .env      -> shared/.env             lien (pas de copie)
│       ├── storage   -> shared/storage          lien (pas de copie)
│       └── …          code, vendor/, public/build/ (front compilé)
└── shared/
    ├── .env                                     configuration de production (droits 640)
    └── storage/                                 documents, sessions, journaux, caches
```

| Composant | Rôle |
|---|---|
| Apache (`mpm_event` + `proxy_fcgi`) | Sert `current/public` en HTTPS, certificat Let's Encrypt renouvelé par `certbot.timer`. `ServerTokens Prod`, `ServerSignature Off`, `flushpackets` vers PHP-FPM (§ 12). |
| PHP-FPM, pool `memo_pme` | Socket `/run/php/memo_pme.sock`. 6 processus au plus, `memory_limit` 256M, `upload_max_filesize` 12M, `post_max_size` 13M. `expose_php=Off`, `process_control_timeout = 20s` (§ 10). |
| MariaDB 11.8 | Base `memo_pme`, utilisateur `memo_pme` (droits limités à cette base). Écoute en local seulement. Type `VECTOR` disponible. |
| Ollama | Écoute sur `127.0.0.1:11434`. Modèles `llama3.2` (chat), `nomic-embed-text` (embeddings) et `qwen2.5:1.5b` (secours, voir § 7). `OLLAMA_NUM_PARALLEL=1`, deux modèles chargés en permanence (`OLLAMA_MAX_LOADED_MODELS=2`, `OLLAMA_KEEP_ALIVE=-1`). |
| `memo-ollama-warmup.service` (systemd) | Après chaque démarrage d'Ollama, charge le modèle du chat (avec `num_ctx` = `LLM_CONTEXT_TOKENS`, 4096 par défaut, la taille que l'application envoie à chaque question) et celui des embeddings lus dans le `.env` (copie de `.github/deploy/memo-ollama-warmup.sh` dans `/usr/local/bin/memo-ollama-warmup`). |
| `memo-queue.service` (systemd) | Worker de la file d'attente (`queue:work --queue=default,indexing`, 60 s, 1 essai par défaut), sous `www-data`, relancé s'il s'arrête. Il lit `default` avant `indexing` (voir § 9). |
| `/etc/cron.d/memo-pme` | `schedule:run` chaque minute (extraction en attente, etc.). |
| Utilisateur `deploy` | Reçoit les déploiements. Pas de mot de passe. `sudo` limité à `systemctl reload php8.4-fpm`, `systemctl restart memo-queue` et `systemctl is-active memo-queue`. |
| `/usr/local/bin/memo-deploy` | Script de déploiement (copie de `.github/deploy/memo-deploy.sh`), propriété de root. |

La clé SSH de GitHub Actions est celle de `deploy`, jamais celle de root. Dans
`~deploy/.ssh/authorized_keys`, elle est écrite sous la forme
`command="/usr/local/bin/memo-deploy",restrict ssh-ed25519 …` : elle ne peut lancer que
`deploy <sha>`, `rollback` et `releases`, ni shell, ni autre commande, ni redirection de port.

## 2. Premier déploiement, pas à pas

À faire une seule fois, en root sur la VM. Ce qui suit a été fait pour ce projet ; on garde les
commandes pour pouvoir recommencer sur une autre machine.

1. **Paquets** : `apt install composer unzip php8.4-fpm php8.4-intl php8.4-bcmath` (PHP, MariaDB ≥ 11.7,
   Apache et Git étaient déjà là ; les extensions PHP `curl`, `mbstring`, `mysql`, `xml` et
   `zip` sont aussi nécessaires). Node n'est pas nécessaire.
2. **Swap** de 2 Go permanent (`fallocate`, `mkswap`, ligne dans `/etc/fstab`, `vm.swappiness=10`).
3. **Ollama** : script officiel, puis `ollama pull nomic-embed-text`, `ollama pull llama3.2` et
   `ollama pull qwen2.5:1.5b`. Un fichier `/etc/systemd/system/ollama.service.d/memo-pme.conf` fixe
   `OLLAMA_HOST=127.0.0.1:11434`, `OLLAMA_NUM_PARALLEL=1`, `OLLAMA_MAX_LOADED_MODELS=2` et `OLLAMA_KEEP_ALIVE=-1`
   (avec un seul modèle chargé, chaque embedding déchargerait le modèle du chat : 4 à 8 s de plus par question).
   Préchauffage au démarrage (en root, depuis une copie du dépôt) :
   ```
   install -o root -g root -m 755 .github/deploy/memo-ollama-warmup.sh /usr/local/bin/memo-ollama-warmup
   install -o root -g root -m 644 .github/deploy/memo-ollama-warmup.service /etc/systemd/system/
   systemctl daemon-reload && systemctl enable memo-ollama-warmup && systemctl restart ollama
   curl -s 127.0.0.1:11434/api/ps   # les deux modèles, "expires_at" en 2319 (jamais déchargés)
   ```
   Comme `memo-deploy.sh`, ces fichiers ne sont pas déployés par le pipeline : après une modification, les réinstaller à la main.
4. **PHP-FPM** : pool `/etc/php/8.4/fpm/pool.d/memo_pme.conf` ; `expose_php = Off` dans `fpm/php.ini` ;
   `UMask=0002` pour `php8.4-fpm` (drop-in systemd) afin que `deploy` et `www-data` écrivent tous deux dans `storage/` ;
   `process_control_timeout = 20s` dans `fpm/php-fpm.conf` (§ 10). Contenu du pool :
   ```ini
   [memo_pme]
   user = www-data
   group = www-data
   listen = /run/php/memo_pme.sock
   listen.owner = www-data
   listen.group = www-data
   listen.mode = 0660
   pm = dynamic
   pm.max_children = 6
   pm.start_servers = 2
   pm.min_spare_servers = 1
   pm.max_spare_servers = 3
   pm.max_requests = 500
   catch_workers_output = yes
   php_admin_value[memory_limit] = 256M
   php_admin_value[upload_max_filesize] = 12M
   php_admin_value[post_max_size] = 13M
   php_admin_flag[display_errors] = off
   php_admin_flag[log_errors] = on
   ```
5. **Apache** : `a2dismod php8.4 mpm_prefork`, `a2enmod mpm_event proxy proxy_fcgi`, `a2enconf php8.4-fpm`,
   `ServerTokens Prod` et `ServerSignature Off` dans `conf-available/security.conf`. Sauvegarde préalable de
   `/etc/apache2` et `/etc/php/8.4` dans une archive en `chmod 600`.
6. **Base de données** : `CREATE DATABASE memo_pme CHARACTER SET utf8mb4`, utilisateur `memo_pme@localhost`
   avec un mot de passe aléatoire (`openssl rand -hex 24`) et `GRANT ALL` sur cette base seulement.
7. **Utilisateur et dossiers** : `useradd -m -G www-data deploy` (mot de passe verrouillé) ; dossiers
   `releases/` et `shared/storage/…` en `2775 deploy:www-data` (setgid).
8. **`shared/.env`** (droits 640), à partir de `.env.example` : `APP_NAME="Mémo_PME"`, `APP_LOCALE=fr`,
   `APP_FALLBACK_LOCALE=fr`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`,
   `SESSION_SECURE_COOKIE=true`, `LOG_LEVEL=warning`, `LOG_STACK=daily` (14 jours gardés), `DB_*`, `LLM_*` et `EMBED_*` (Ollama local,
   `EMBED_DIM=768`), `RAG_TOP_K=4`, `RAG_INDEX_QUEUE=indexing` (§ 9), `MAIL_MAILER=smtp`. `APP_KEY` et `DB_PASSWORD` sont générés sur le serveur.
   Les trois lignes `MAIL_USERNAME`, `MAIL_PASSWORD` et `MAIL_FROM_ADDRESS` (compte SMTP Brevo) sont
   remplies à la main en SSH ; l'adresse d'expéditeur doit être **validée dans Brevo**.
9. **Service du worker** : `/etc/systemd/system/memo-queue.service`, puis `systemctl daemon-reload` et
   `systemctl enable memo-queue`. Il démarre au premier déploiement.
   ```ini
   [Unit]
   Description=Mémo_PME - worker de la file d'attente
   After=network.target mariadb.service

   [Service]
   User=www-data
   Group=www-data
   UMask=0002
   WorkingDirectory=/var/www/memo_pme/current
   ExecStart=/usr/bin/php -d memory_limit=512M artisan queue:work --queue=default,indexing --timeout=60 --tries=1 --sleep=3 --max-time=3600
   Restart=always
   RestartSec=5
   MemoryMax=1G
   NoNewPrivileges=true
   PrivateTmp=true

   [Install]
   WantedBy=multi-user.target
   ```
   Tâches planifiées, dans `/etc/cron.d/memo-pme` :
   ```
   * * * * * www-data [ -d /var/www/memo_pme/current ] && cd /var/www/memo_pme/current && /usr/bin/php artisan schedule:run >/dev/null 2>&1
   ```
10. **Script de déploiement** : `install -o root -g root -m 755 .github/deploy/memo-deploy.sh /usr/local/bin/memo-deploy`.
    **Pour une autre adresse**, remplacer dans le script installé la valeur par défaut de `HOST` (`MEMO_HOST`) :
    le contrôle `/up` l'utilise, et avec l'ancienne adresse chaque déploiement serait annulé.
    Après chaque modification de ce fichier dans le dépôt, le réinstaller de la même façon (c'est volontaire :
    le pipeline ne peut pas modifier le script qui le contrôle).
11. **Clé de déploiement** : `ssh-keygen -t ed25519 -N ""` sur une machine de confiance ; la clé publique va dans
    `~deploy/.ssh/authorized_keys` avec le préfixe de l'étape § 1 ; la clé privée va dans le secret GitHub
    `DEPLOY_SSH_KEY`, puis est effacée.
12. **Sudo** : `/etc/sudoers.d/deploy-memo-pme` (vérifié avec `visudo -cf`) :
    ```
    deploy ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.4-fpm, /usr/bin/systemctl restart memo-queue, /usr/bin/systemctl is-active memo-queue
    ```
13. **Vhost** `000-default-le-ssl.conf` (copie `.bak-AAAAMMJJ` avant modification) : `DocumentRoot
    /var/www/memo_pme/current/public`, `Options -Indexes +FollowSymLinks`, `AllowOverride All`, et un
    `SetHandler "proxy:unix:/run/php/memo_pme.sock|fcgi://localhost"` pour les fichiers `.php`, suivi du bloc
    `flushpackets` (§ 12).
    Vhost du port 80 (`000-default.conf`, copie `.bak` avant modification) : toute requête, quel que soit le
    nom d'hôte demandé (adresse IP comprise), est redirigée en 301 vers `https://memo.example.org`,
    sauf `/.well-known/acme-challenge/` : certbot renouvelle le certificat avec le plugin `apache` et a besoin
    de répondre à ce défi (vérifié avec `certbot renew --dry-run`). Sans cette règle, l'ancien contenu de
    `/var/www/html` restait atteignable par l'IP.
    Une version provisoire (page « Mise en ligne en cours ») est placée dans `releases/000-placeholder` tant
    que rien n'est déployé : le premier déploiement automatique la remplace.
14. **Premier administrateur**, après le premier déploiement : créer son compte par la page d'inscription,
    valider l'adresse email, puis lancer `memo:make-admin` (voir § 8).

## 3. Déploiement automatique

Fichier : `.github/workflows/deploy.yml`. Il se déclenche quand le workflow **CI** se termine avec succès
sur un push de `main` (jamais pour une pull request, jamais si la CI échoue).

1. Il vérifie que le commit est toujours le plus récent de `main` (sinon il s'efface devant le suivant).
2. Il récupère le code, installe Node 24, lance `npm ci` et `npm run build` (le serveur n'a pas Node).
3. Il fabrique `release.tar.gz` sans `.git`, `node_modules`, `tests`, `docs`, `storage`, `.env*`.
4. Il écrit la clé SSH dans un fichier temporaire (`chmod 600`) avec `known_hosts`, puis envoie l'archive à
   `deploy@HÔTE` par `ssh … "deploy <sha>"`.
5. Sur le serveur, `memo-deploy` : décompresse dans `releases/<date>-<sha7>`, crée les liens `.env` et
   `storage`, lance `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`,
   `config:cache`, `route:cache`, `view:cache`, `event:cache`, bascule `current` de façon atomique,
   **vide la file des questions** (`php artisan ai:drain --wait=180`, voir § 10), recharge PHP-FPM, rouvre la file
   (`ai:drain --release`), lance `queue:restart`, puis appelle `/up` (jusqu'à 10 essais). Si `/up` ne répond pas,
   **retour automatique** à la version précédente et le job échoue.
6. Il garde les 5 dernières versions.
7. Le job appelle ensuite `https://HÔTE/up` depuis GitHub : `{"status":"ok"}` est exigé, sinon le job
   échoue avec une erreur claire. La clé SSH est effacée en fin de job.

Secrets GitHub (Settings → Secrets and variables → Actions) : `DEPLOY_HOST`, `DEPLOY_USER` (= `deploy`),
`DEPLOY_SSH_KEY` (clé privée de `deploy`), `DEPLOY_KNOWN_HOSTS` (ligne `known_hosts` du serveur, lue sur le
serveur : `cat /etc/ssh/ssh_host_ed25519_key.pub`).

## 4. Retour en arrière

```bash
ssh root@VM sudo -u deploy /usr/local/bin/memo-deploy releases    # liste, * = active
ssh root@VM sudo -u deploy /usr/local/bin/memo-deploy rollback    # revient à la version précédente
```

Le retour est un simple changement du lien `current` suivi du rechargement de PHP-FPM, sans vidage de la file
(un retour arrière doit rester immédiat : une réponse du chat en cours est alors coupée). **Les migrations
déjà appliquées ne sont pas annulées** : une migration doit donc rester compatible avec la version
précédente du code (ajouter une colonne, jamais en supprimer dans le même déploiement).
Pour corriger la cause, faire un `git revert` sur `main` : le pipeline redéploie l'état corrigé.

## 5. Dépannage

| Symptôme | Cause probable et remède |
|---|---|
| Le job échoue à l'étape SSH | Secret `DEPLOY_KNOWN_HOSTS` périmé (le serveur a une nouvelle clé d'hôte) ou `DEPLOY_SSH_KEY` erroné ; vérifier avec `ssh -i clé deploy@HÔTE releases`. |
| `identifiant de commit invalide` / `action inconnue` | Le script refuse toute autre commande : c'est normal. |
| `les fichiers front compilés manquent` | `npm run build` n'a pas produit `public/build/manifest.json`. |
| Échec de `composer install` | Extension PHP manquante : `composer check-platform-reqs` sur le serveur. |
| Échec de `migrate` | La version précédente reste en ligne (la bascule n'a pas eu lieu) ; lire la sortie du job. |
| `/up` ne répond pas, retour automatique | `tail /var/www/memo_pme/shared/storage/logs/laravel-*.log`, `journalctl -u php8.4-fpm`, `/var/log/apache2/error.log`. |
| Erreur 500 juste après une bascule | `.env` incomplet : l'application refuse de démarrer en production avec `MAIL_MAILER=log` ou `array`. |
| Les emails ne partent pas | `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` vides, ou adresse d'expéditeur non validée dans Brevo. Après modification du `.env`, `sudo -u deploy php artisan config:cache` dans `current`, puis `systemctl reload php8.4-fpm`. |
| Un document reste « en attente » | `systemctl status memo-queue`, `journalctl -u memo-queue`. |
| Un document reste « en attente d'indexation » alors que son texte est extrait | `SELECT queue, COUNT(*) FROM jobs GROUP BY queue;` : si des jobs attendent dans `indexing`, le worker ne lit pas cette file (`ps -o args= -C php` doit montrer `--queue=default,indexing`) ; voir § 9. |
| La première question après un redémarrage est lente | Préchauffage en échec : `journalctl -u memo-ollama-warmup` (il lit `LLM_MODEL` et `EMBED_MODEL` dans `shared/.env`) ; `curl -s 127.0.0.1:11434/api/ps` doit lister les deux modèles, le chat avec `"context_length":4096` (sinon la première question recharge le modèle : réinstaller le script, § 11). Relancer : `systemctl start memo-ollama-warmup`. |
| Une facture reste sans email | Chercher `Email de facture abandonné` dans `storage/logs/laravel.log` (et « Facture : email abandonné » dans le journal d'administration) : après `billing.invoices.email_max_attempts` essais (5), l'envoi n'est plus retenté ; la facture reste téléchargeable. Corriger le SMTP, puis remettre `email_attempts` à 0 sur la facture (`UPDATE invoices SET email_attempts = 0 WHERE id = …`) : le cron renvoie l'email. |
| Une facture n'a pas de bouton « XML » | Normal pour une facture d'avant la 23.4 ou d'un abonné sans adresse (`données manquantes` dans les logs). Sinon, chercher `Facture électronique non produite` dans `storage/logs/laravel.log` : le cron la rejoue, puis l'abandonne après `billing.invoices.xml_max_attempts` essais (5). Une fois la cause corrigée, remettre `xml_attempts` à 0 (`UPDATE invoices SET xml_attempts = 0 WHERE id = …`). Le PDF déjà envoyé ne change pas. |
| Une facture reste « en cours de préparation » | Même cause (worker arrêté) ou PDF en échec : chercher `Facture non générée` dans `storage/logs/laravel.log`. Le cron relance seul `billing:generate-missing-invoices` toutes les 10 minutes ; pour forcer : `sudo -u www-data php artisan billing:generate-missing-invoices --sync --grace=0`. La même commande refait un fichier de facture disparu (le lien de téléchargement donnait une 404). |
| `storage` : permission refusée | Fichiers créés avec un `umask` 022 ; corriger avec `chgrp -R www-data` et `chmod -R g+rwX` sur `shared/storage`. |
| Une valeur du `.env` ne change rien | La configuration est en cache : relancer `php artisan config:cache` puis recharger PHP-FPM (le prochain déploiement le fait aussi). |
| Le nom de l'application est faux dans les pages et les emails | Faute dans `APP_NAME` du `.env` du serveur (le nom attendu est `Mémo_PME`, avec l'underscore). |
| Le lien de l'email passe par `sendibt3.com` | Brevo réécrit les liens pour compter les clics : le lien signé fonctionne, mais l'adresse du site est masquée. Désactiver le suivi des clics dans Brevo (réglages des emails transactionnels). |

## 6. Recette en production

Faite le 22/12/2026 sur le site en production après le premier déploiement automatique.

- `curl -I` : HTTPS 200, HTTP redirigé en 301, `Server: Apache` sans version, pas de `X-Powered-By`,
  `Strict-Transport-Security`, CSP avec nonce, `X-Frame-Options`, `nosniff`, cookies `secure` et `httponly`.
  `.env`, `artisan`, `composer.json`, `storage/logs` et les anciens scripts répondent 404.
- Chrome : inscription avec une adresse yopmail.com, email de validation reçu (par Brevo), connexion
  automatique après validation, dépôt d'un TXT, d'un PDF et d'un DOCX (les trois passent à « Texte prêt » en
  quelques secondes grâce au worker), page de détail, mode clair et sombre, affichage mobile (500 px),
  aucune erreur CSP dans la console. Le compte de test a ensuite été supprimé par `/profil` : plus aucun
  utilisateur, document ni fichier sur le serveur.
- Reverse proxy : aucun. L'adresse IP enregistrée dans le journal d'activité est l'adresse publique réelle
  du visiteur et Apache ne reçoit pas d'en-tête `X-Forwarded-For`, donc `trustProxies` n'est pas configuré.

### Vérifications après chaque déploiement

```bash
curl -s https://memo.example.org/up                                    # {"status":"ok"}
ssh memo-vm sudo -u deploy /usr/local/bin/memo-deploy releases          # la version active porte le commit attendu
ssh memo-vm systemctl is-active apache2 php8.4-fpm mariadb ollama memo-queue
ssh memo-vm "cd /var/www/memo_pme/current && sudo -u www-data php artisan ai:check --quick"
```

Puis, dans le navigateur : la page d'accueil, une connexion, la liste des documents. Après un changement du chat,
de l'IA, d'Apache ou de PHP-FPM : poser une question et vérifier que la réponse arrive mot à mot (§ 12).

### Contrôle de la couche IA

Après un déploiement, ou quand le chat répond mal (détail et exemple de sortie : [`docs/ai.md`](ai.md) § 7) :

```bash
ssh memo-vm "cd /var/www/memo_pme/current && sudo -u www-data php artisan ai:check"          # mesure réelle
ssh memo-vm "cd /var/www/memo_pme/current && sudo -u www-data php artisan ai:check --quick"  # configuration seulement
```

Code de sortie `0` si tout va bien, `1` sinon. `--force` mesure la génération même quand une question est en cours.

## 7. Limites connues

- **Modèle de génération** (mesures de la tâche 18.1, détail dans `scripts/llm-bench/RAPPORT.md`) : `llama3.2`
  avec `RAG_TOP_K=4` et des extraits d'environ 500 caractères. Sans GPU, le premier mot arrive après
  environ 18 s (lecture du prompt à 25-30 tokens/s), la réponse complète vers 30 s ; le streaming est donc
  indispensable. Mémoire : environ 3 Go pour `llama3.2` et `nomic-embed-text` chargés ensemble, il reste
  plus de 4 Go à Apache, PHP-FPM et MariaDB, sans swap.
- **Modèle de secours** : `LLM_MODEL=qwen2.5:1.5b` dans `shared/.env` (puis `config:cache` et
  `systemctl restart ollama` pour que le préchauffage le charge à la place de `llama3.2`). Deux fois plus
  rapide (premier mot vers 10 s, réponse complète vers 14 s), environ 1,2 Go. Limites mesurées : il ne cite
  presque jamais ses sources, recopie parfois les extraits au lieu de conclure, a manqué une fois la réponse
  à une question qui croise deux documents ; il n'a jamais inventé de réponse à une question hors des
  documents. À réserver à une démo où la vitesse compte plus que la précision.
- HSTS est à 1 jour (voir `docs/security.md`).
- La VM est une VM d'école qui sera supprimée : ce document permet de tout refaire.

## 8. Créer un administrateur

Le rôle administrateur ne se donne pas depuis le navigateur : la commande `memo:make-admin` le donne à un
compte **existant**, **actif** et dont l'**email est validé** (les pages d'administration exigent les deux).

```bash
ssh root@VM
cd /var/www/memo_pme/current
sudo -u deploy sh -c 'umask 002 && php artisan memo:make-admin prenom.nom@example.com'
```

- `umask 002` : si la commande écrit dans `storage/` (journal Laravel), `www-data` doit pouvoir y écrire ensuite.
- Réponses possibles : « … est maintenant administrateur. » (succès), « … est déjà administrateur. » (rien
  n'est changé), « Aucun compte n'utilise l'adresse … », « Ce compte est désactivé … », « Ce compte n'a pas
  encore validé son adresse email … » (code de sortie 1 dans ces trois derniers cas).
- La promotion est inscrite au journal d'activité (`admin.user_promoted`, sans auteur ni adresse IP, la
  commande venant de la console) et visible dans **Administration → Journal**.
- Le lien **Administration** apparaît dans la barre latérale au prochain chargement de page.
- Retirer le rôle : il n'y a pas de commande ; en dernier recours, `php artisan tinker` puis
  `User::where('email', '…')->first()->forceFill(['role' => App\Enums\UserRole::User])->save();`.
  Le modèle refuse de rétrograder, désactiver ou supprimer le **dernier administrateur actif**.

## 9. File d'indexation des documents (`indexing`)

L'indexation (calcul des embeddings, tâche 19.2) tourne en petits jobs sur une file à part, `indexing`. Un
worker lit les files dans l'ordre donné : avec `--queue=default,indexing`, une extraction ou une facture qui
arrive attend au plus UN lot d'indexation (quelques secondes) au lieu de tous les lots d'un gros document.

**Ordre à respecter** (sinon les jobs d'indexation attendent dans une file que personne ne lit) :

1. **Worker d'abord.** Copie de sauvegarde, puis ajout de l'option :
   ```bash
   cp -a /etc/systemd/system/memo-queue.service /root/memo-queue.service.bak-AAAAMMJJ
   # ExecStart=/usr/bin/php -d memory_limit=512M artisan queue:work --queue=default,indexing --timeout=60 --tries=1 --sleep=3 --max-time=3600
   systemctl daemon-reload && systemctl restart memo-queue
   ```
2. **Vérifier que le worker lit les deux files** : `ps -o args= -C php | grep queue:work`, puis envoyer un job d'essai
   dans `indexing` et constater qu'il est consommé :
   ```bash
   cd /var/www/memo_pme/current
   sudo -u www-data env HOME=/tmp php artisan tinker --execute 'dispatch(function () { logger()->info("essai file indexing"); })->onQueue("indexing");'
   sleep 6; journalctl -u memo-queue --since "1 min ago" | tail -3
   sudo -u www-data env HOME=/tmp php artisan tinker --execute 'echo DB::table("jobs")->where("queue", "indexing")->count();'   # 0
   ```
3. **Seulement ensuite**, dans `shared/.env` : `RAG_INDEX_QUEUE=indexing` (en tant que `deploy`, pour garder propriétaire et droits :
   `sudo -u deploy sed -i` ou ajout de la ligne), puis `sudo -u deploy php artisan config:cache` dans `current`,
   `systemctl reload php8.4-fpm` et `systemctl restart memo-queue`. Le prochain déploiement refait `config:cache` lui-même.

**Retour en arrière** : dans l'ordre inverse. D'abord retirer `RAG_INDEX_QUEUE` du `.env` (+ `config:cache`, rechargement
PHP-FPM, redémarrage du worker) ; puis, si des jobs attendent encore dans `indexing`,
`UPDATE jobs SET queue = 'default' WHERE queue = 'indexing';` ; et seulement après remettre l'ancien `ExecStart`
(copie `.bak`).

**Réglages** (tous facultatifs, voir `docs/ai.md` § 10) : `RAG_INDEX_CHUNKS_PER_JOB` (4 morceaux par job : un lot doit
durer moins de 55 s même quand le chat sature les 4 vCPU ; mesuré sur la VM avec des lots de 8 : 2 à 5 s au repos, jusqu'à 28 s pendant une génération du chat), `RAG_INDEX_QUEUE`. Aucune variable n'est obligatoire :
le `.env` de production n'a pas besoin de changer pour que la tâche 19.2 fonctionne (file `default`).

Surveiller : `journalctl -u memo-queue -f` (une ligne `EmbedDocumentChunks` par lot) ; l'avancement d'un document :
`SELECT id, indexing_status, indexing_processed, indexing_total FROM documents;`. Un échec se lit dans
`documents.indexing_failure` et dans `storage/logs/laravel.log` (« Indexation du document impossible. », sans contenu).


**Maintenance (tâche 19.4)** : indexer les documents déjà présents après une mise en production, avec la file qui travaille :
```bash
cd /var/www/memo_pme/current
sudo -u www-data env HOME=/tmp php artisan documents:index-pending --dry-run   # nombre de documents, aucun contenu
sudo -u www-data env HOME=/tmp php artisan documents:index-pending             # barre de progression, 3 documents à la fois
```
`documents:reindex` (`--document=`, `--user=`, `--all`, `--stale`) et `documents:reextract` s'utilisent de la même façon (voir `docs/ai.md` § 12).
La commande planifiée `documents:recover-indexing` (cron `schedule:run`, toutes les 10 minutes) passe en échec les indexations bloquées.

**Worker arrêté** : le tableau de bord de l'administration affiche le nombre de documents qui attendent leur lecture ou
leur préparation depuis plus de 10 minutes (`DOCUMENT_INDEXING_WATCH_MINUTES`), avec une alerte s'il y en a (et une autre pour les préparations sans progrès) ;
`php artisan ai:check` écrit alors « ATTN Documents en attente ». Vérifier avec `systemctl status memo-queue`, puis
`sudo systemctl restart memo-queue`. La page du document, elle, cesse de se rafraîchir et le dit à l'utilisateur.

Aucune variable obligatoire : `RAG_INDEX_PAUSE*` sont facultatives (pause de l'indexation pendant le chat, actives par défaut).

## 10. Rechargement de PHP-FPM et réponses du chat en cours

**Constat (24/12/2026, vérifié sur la VM avec une instance PHP-FPM à part).** `systemctl reload php8.4-fpm` envoie
`SIGUSR2` au processus maître. Avec `process_control_timeout = 0` (défaut de Debian), les requêtes en cours sont
coupées net : une réponse du chat (45 à 90 s) s'arrêtait au milieu. Avec un délai, PHP-FPM attend la fin des
requêtes en cours, mais **ne sert aucune nouvelle requête pendant ce temps** (une requête lancée pendant le
rechargement a attendu 14 s) : un délai de 150 à 180 s bloquerait tout le site, et le contrôle `/up` du déploiement
(environ 130 s) déclencherait un retour arrière.

**Réglage retenu.**
1. `memo-deploy` ferme la file des questions avant le rechargement : `php artisan ai:drain --wait=180` refuse les
   nouvelles questions (« De nombreuses questions sont en cours. Réessayez dans une minute. », requête rendue) et attend
   que les questions en cours et en attente finissent (180 s au plus, il réussit toujours) ; puis rechargement, puis
   `ai:drain --release`. Le drapeau (cache `ai-queue:draining`, base de données) s'efface seul après 300 s si le
   déploiement s'arrête avant.
2. `process_control_timeout = 20s` dans `/etc/php/8.4/fpm/php-fpm.conf` : les requêtes courtes (formulaires, envois de
   fichiers) finissent ; le site n'est jamais bloqué plus de 20 s.

Procédure (root, une fois) :
```bash
cp /etc/php/8.4/fpm/php-fpm.conf /etc/php/8.4/fpm/php-fpm.conf.bak-20261224
sed -i 's/^;process_control_timeout = 0$/process_control_timeout = 20s/' /etc/php/8.4/fpm/php-fpm.conf
php-fpm8.4 -t && systemctl reload php8.4-fpm
curl -s https://memo.example.org/up                     # {"status":"ok"}
# Après toute modification de .github/deploy/memo-deploy.sh, le réinstaller (voir § 2) :
install -o root -g root -m 755 /tmp/memo-deploy.sh /usr/local/bin/memo-deploy
```
Retour arrière : `cp /etc/php/8.4/fpm/php-fpm.conf.bak-20261224 /etc/php/8.4/fpm/php-fpm.conf && systemctl reload php8.4-fpm`.

Ce qui reste coupé : une réponse qui dure plus de 180 s au moment d'un déploiement, et toute réponse lors d'un retour
arrière ou d'un redémarrage du serveur. Le signe de vie de la réservation (docs/ai.md) débloque alors le compte après 30 s
et rend la requête.

## 11. Taille du contexte du modèle (`LLM_CONTEXT_TOKENS`, tâche 20.3)

L'application envoie `num_ctx` à chaque génération (`LLM_CONTEXT_TOKENS`, facultative, 4096 par défaut) et calcule le budget du prompt avec cette valeur (`docs/ai.md` § 16). Le préchauffage charge le modèle avec la même valeur : si les deux diffèrent, Ollama recharge le modèle à la première question (plusieurs secondes de plus).

Après toute modification de `.github/deploy/memo-ollama-warmup.sh` (root) :
```bash
cp /usr/local/bin/memo-ollama-warmup /root/memo-ollama-warmup.bak-$(date +%Y%m%d)
install -o root -g root -m 755 /tmp/memo-ollama-warmup.sh /usr/local/bin/memo-ollama-warmup
systemctl start memo-ollama-warmup && journalctl -u memo-ollama-warmup -n 5   # « chargé (num_ctx 4096) »
curl -s 127.0.0.1:11434/api/ps                                                  # llama3.2 : "context_length":4096
```
Changer la taille : `LLM_CONTEXT_TOKENS` dans `shared/.env` (1024 à 131072 ; plus grand = plus de mémoire), `php artisan config:cache` dans `current`, puis `systemctl start memo-ollama-warmup`.

## 12. Réponse du chat en direct : `flushpackets` (tâche 21.2)

Sans réglage, `mod_proxy_fcgi` garde les morceaux de la réponse du chat par blocs d'environ 8 Ko : le texte arrive en quelques blocs au lieu de mot à mot. Le vhost HTTPS (`/etc/apache2/sites-available/000-default-le-ssl.conf`) contient donc, après le `<FilesMatch "\.php$">` :

```apache
<Proxy "unix:/run/php/memo_pme.sock|fcgi://localhost">
    ProxySet flushpackets=on
</Proxy>
```

Le nom du bloc est celui du travailleur du `SetHandler` (forme `unix:…|fcgi://localhost`). Appliqué le 25/12/2026, copie `000-default-le-ssl.conf.bak-20261225`. Procédure suivie (root) : copie `.bak`, modification, `apache2ctl configtest`, `sudo -u www-data php artisan ai:drain --wait=120`, `systemctl reload apache2`, `php artisan ai:drain --release`, `/up`, puis mesure dans Chrome (onglet Réseau : un morceau toutes les 0,2 à 0,4 s).

Retour arrière : remettre la copie `.bak-20261225`, `apache2ctl configtest`, même vidage de la file puis `reload`. Le fichier est hors du dépôt : après toute réinstallation du vhost, ce bloc est à remettre.

Vérification après un changement d'Apache ou de PHP-FPM : poser une question dans le chat et noter l'heure d'arrivée des morceaux (MutationObserver sur `[wire:stream=answer]`, ou onglet Réseau) : des blocs de 30 à 50 morceaux arrivant d'un coup signalent un tampon.

## 13. Calcul des coûts des anciennes requêtes IA (`ai:compute-costs`, tâche 22.5)

Après le premier déploiement de la 22.5, les lignes de `ai_requests` enregistrées avant la 22.1 n'ont pas de coût. Deux temps, le second seulement avec l'accord du propriétaire :

1. Simulation, sans aucune écriture (à montrer avant de continuer) :

       ssh memo-vm "cd /var/www/memo_pme/current && sudo -u www-data php artisan ai:compute-costs --dry-run"

2. Calcul réel (écrit en base de production) :

       ssh memo-vm "cd /var/www/memo_pme/current && sudo -u www-data php artisan ai:compute-costs"

La commande est sûre à relancer (une ligne déjà calculée n'est jamais modifiée). Détail des règles, dont le prix de départ appliqué aux requêtes plus anciennes que la grille : `docs/ai.md` § 29.

## 14. Compte de démonstration (tâche 25.4)

Deux commandes, à lancer **en `www-data`** (les fichiers déposés doivent être lisibles par le worker) :

```bash
cd /var/www/memo_pme/current
sudo -u www-data php artisan demo:import-corpus <numéro> --dry-run
sudo -u www-data php artisan demo:import-corpus <numéro>
sudo -u www-data php artisan demo:reset-account <numéro> --dry-run
```

- `demo:import-corpus` dépose `demo/corpus/documents` (fictif) avec les règles et le service du site. La limite de
  20 dépôts par heure s’applique : **trois passages** pour les 42 fichiers. Les fichiers déjà déposés sont sautés.
  L’adresse du compte est affichée et une confirmation demandée : la lire avant de répondre.
  Le courrier scanné est accepté au dépôt, puis sa lecture échoue : c’est attendu.
- `demo:reset-account` supprime les documents et les conversations du compte (confirmation demandée). Le compte,
  ses requêtes, ses achats et ses factures restent. Elle refuse un compte sans document du corpus ;
  s’il a aussi d’autres documents (dépôt fait pendant la démonstration), ajouter `--with-other-documents`.
- Les deux refusent un administrateur, un compte désactivé ou non validé.
- Suppression complète après la soutenance : le titulaire supprime son compte depuis la page Profil. Restent les
  factures (10 ans), les achats sans compte, les coûts IA sans compte et le journal (12 mois, titres anonymisés).

## 15. Sauvegardes

**Aucune sauvegarde automatique n'existe en production** (vérifié le 31/12/2026 : aucune tâche planifiée ni
aucun service ne copie la base ou les fichiers). Les seules copies présentes dans `/root` ont été faites à la main
avant des modifications, et elles sont sur le même disque que le site. La perte de la VM ferait perdre les
comptes, les documents, les conversations et les factures. Le code, lui, est dans le dépôt Git.

La sauvegarde manuelle ci-dessous a été faite **une fois sur le serveur**, le 31/12/2026, puis restaurée avec
succès dans une base jetable hors du serveur. **La restauration sur le serveur n'a jamais été essayée.**

**À sauvegarder** : la base `memo_pme`, `shared/storage/app/private` (documents et factures) et `shared/.env`
(sans son `APP_KEY`, les sessions et les liens signés ne sont plus valables).

```bash
# En root sur le serveur. L'archive contient des données personnelles et des secrets.
umask 077
DOSSIER=/root/sauvegarde-$(date +%Y%m%d-%H%M)
mkdir "$DOSSIER"
mariadb-dump --single-transaction --hex-blob memo_pme > "$DOSSIER/memo_pme.sql"
tar -czf "$DOSSIER/fichiers.tar.gz" -C /var/www/memo_pme/shared .env storage/app/private
(cd "$DOSSIER" && sha256sum memo_pme.sql fichiers.tar.gz > SHA256SUMS)
```

Copier ensuite le dossier **hors du serveur** et vérifier la copie. Ne supprimer la copie du serveur que si les
deux lignes affichent « Réussi » :

```bash
# Sur le poste. Remplacer le nom du dossier par celui créé ci-dessus.
umask 077
scp -r root@memo.example.org:/root/sauvegarde-AAAAMMJJ-HHMM .
cd sauvegarde-AAAAMMJJ-HHMM && sha256sum -c SHA256SUMS
```

Puis **chiffrer la copie** sans attendre. `--hex-blob` écrit les vecteurs en hexadécimal. Les comptes supprimés depuis la sauvegarde y sont
encore : ne pas la garder plus longtemps que nécessaire.

**Chiffrer** (AES-256). La phrase de passe est demandée par `gpg` : ne jamais la mettre dans une commande, un
fichier ou ce dépôt. Sans elle, la sauvegarde est perdue. Les fichiers en clair ne sont effacés que si le contenu
déchiffré correspond aux empreintes, et la copie de vérification reste en mémoire.

```bash
# Sur le poste, dans un terminal, depuis le dossier de la sauvegarde.
export GPG_TTY=$(tty)
tar -cf - memo_pme.sql fichiers.tar.gz |
    gpg --no-symkey-cache --symmetric --cipher-algo AES256 --s2k-digest-algo SHA512 --s2k-count 65011712 \
        -o sauvegarde.tar.gpg
verif=$(mktemp -d "$XDG_RUNTIME_DIR/verif.XXXXXX")
gpg --no-symkey-cache --decrypt sauvegarde.tar.gpg | tar -xf - -C "$verif" &&
    (cd "$verif" && sha256sum -c "$OLDPWD/SHA256SUMS") &&
    shred -u memo_pme.sql fichiers.tar.gz
rm -rf "$verif"
```

Sur un SSD, `shred` ne garantit pas l'effacement physique : garder le disque du poste chiffré reste préférable.

La copie du 31/12/2026 est chiffrée ainsi : son dossier ne contient plus que `sauvegarde.tar.gpg` et `SHA256SUMS`, et la
base jetable des essais a été supprimée avec son volume Docker le 01/01/2027. Pour un essai dans un conteneur, le
supprimer avec `docker rm -f -v`, sinon le volume, donc la copie de la base, reste sur le poste.

**Déchiffrer** avant une restauration, dans un dossier en mémoire, à copier ensuite sur le serveur puis à
supprimer :

Si la commande affiche « ARRÊTER », ne rien restaurer : la sauvegarde est abîmée ou mal copiée.

```bash
# Sur le poste, dans un terminal, depuis le dossier de la sauvegarde.
export GPG_TTY=$(tty)
clair=$(mktemp -d "$XDG_RUNTIME_DIR/restauration.XXXXXX")
(set -o pipefail; gpg --no-symkey-cache --decrypt sauvegarde.tar.gpg | tar -xf - -C "$clair") &&
    (cd "$clair" && sha256sum -c "$OLDPWD/SHA256SUMS") &&
    scp -r "$clair" root@memo.example.org:/root/restauration ||
    echo "ARRÊTER : sauvegarde illisible ou copie incomplète."
rm -rf "$clair"
```

Sur le serveur, `DOSSIER=/root/restauration` pour la suite (ce dossier ne doit pas exister avant la copie).

**Restaurer** (efface les données actuelles ; `DOSSIER` = le dossier de la sauvegarde). La base est recréée vide
avant l'import, sinon les tables ajoutées depuis la sauvegarde resteraient et bloqueraient les migrations. Les
migrations sont ensuite rejouées pour remettre le schéma au niveau du code en ligne :

```bash
cd /var/www/memo_pme/current
sudo -u www-data php artisan down
systemctl stop memo-queue
mariadb -e 'DROP DATABASE memo_pme; CREATE DATABASE memo_pme CHARACTER SET utf8mb4'
mariadb memo_pme < "$DOSSIER/memo_pme.sql"
sudo -u deploy sh -c 'umask 002 && php artisan migrate --force'
tar -xzf "$DOSSIER/fichiers.tar.gz" -C /var/www/memo_pme/shared storage/app/private
chown -R deploy:www-data /var/www/memo_pme/shared/storage/app/private
chmod -R g+rwX /var/www/memo_pme/shared/storage/app/private
systemctl start memo-queue
sudo -u www-data php artisan up
```

Sur un serveur neuf, remettre aussi `shared/.env` depuis l'archive avant le premier déploiement.

Une fois le site vérifié, **effacer la copie en clair du serveur** : `rm -rf /root/restauration`.
