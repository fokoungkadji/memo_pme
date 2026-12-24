#!/usr/bin/env bash
#
# Mémo_PME : déploiement côté serveur.
#
# Ce script est installé UNE FOIS par root dans /usr/local/bin/memo-deploy (voir docs/deploy.md).
# La clé SSH de GitHub Actions est liée à lui par `command="/usr/local/bin/memo-deploy",restrict`
# dans ~deploy/.ssh/authorized_keys : elle ne peut rien faire d'autre qu'une des actions ci-dessous.
# Comme il appartient à root, un dépôt compromis ne peut pas le modifier.
#
# Actions (lues dans SSH_ORIGINAL_COMMAND, ou dans les arguments en ligne de commande) :
#   deploy <sha1 sur 40 caractères>   archive .tar.gz de la nouvelle version sur l'entrée standard
#   rollback                          revient à la version précédente
#   releases                          liste les versions et indique laquelle est active
#
set -Eeuo pipefail
umask 002

APP_ROOT="${MEMO_APP_ROOT:-/var/www/memo_pme}"
HOST="${MEMO_HOST:-bezout.fokoung-kadji.13h37.io}"
KEEP_RELEASES=5
HEALTH_ATTEMPTS=10
HEALTH_DELAY_SECONDS=3
# Attente maximale des réponses du chat en cours avant le rechargement de PHP-FPM (ai:drain).
DRAIN_WAIT_SECONDS=180
PENDING_RELEASE=""
QUEUE_DRAINING=0

export COMPOSER_HOME="${COMPOSER_HOME:-$HOME/.composer}"
export COMPOSER_NO_INTERACTION=1

log() {
    printf '[memo-deploy] %s\n' "$*" >&2
}

fail() {
    log "ERREUR : $*"
    exit 1
}

# Versions installées (dossiers contenant `artisan`), de la plus ancienne à la plus récente.
list_releases() {
    local dir
    for dir in "$APP_ROOT"/releases/*/; do
        if [ -f "${dir}artisan" ]; then
            printf '%s\n' "${dir%/}"
        fi
    done | sort
}

current_release() {
    readlink -f "$APP_ROOT/current" 2>/dev/null || true
}

# Bascule atomique : le lien est créé à côté puis renommé sur `current`.
switch_to() {
    ln -sfn "$1" "$APP_ROOT/current.tmp"
    mv -Tf "$APP_ROOT/current.tmp" "$APP_ROOT/current"
}

# Recharge PHP-FPM (vide OPcache et le cache de chemins) et demande au worker de redémarrer.
# Le rechargement coupe net les requêtes en cours (process_control_timeout = 20 s au-delà) :
# avec « drain », la file des questions est d'abord fermée et vidée (ai:drain, 180 s au plus),
# pour que les réponses du chat aillent au bout. Un retour arrière recharge tout de suite.
# `|| true` : une version sans ai:drain (retour vers une ancienne version) ne bloque rien.
refresh_runtime() {
    local mode="${1:-now}" reload_status=0
    if [ "$mode" = "drain" ]; then
        log "Vidage de la file des questions (${DRAIN_WAIT_SECONDS} s au plus)"
        QUEUE_DRAINING=1
        php "$APP_ROOT/current/artisan" ai:drain --wait="$DRAIN_WAIT_SECONDS" --no-interaction >&2 || true
    fi
    sudo systemctl reload php8.4-fpm || reload_status=$?
    # Rouvrir la file même si le rechargement a échoué (sinon le chat resterait fermé 5 minutes).
    reopen_queue
    [ "$reload_status" -eq 0 ] || fail "le rechargement de PHP-FPM a échoué"
    php "$APP_ROOT/current/artisan" queue:restart --no-interaction >/dev/null
    systemctl is-active --quiet memo-queue || sudo systemctl restart memo-queue
}

reopen_queue() {
    php "$APP_ROOT/current/artisan" ai:drain --release --no-interaction >/dev/null 2>&1 || true
    QUEUE_DRAINING=0
}

# À la sortie du script, même interrompu (session SSH coupée pendant le vidage, erreur) :
# efface une version à moitié installée et rouvre la file des questions si elle est fermée.
# Le trap lit des variables globales, pas locales.
on_exit() {
    [ -z "$PENDING_RELEASE" ] || rm -rf -- "$PENDING_RELEASE"
    [ "$QUEUE_DRAINING" -eq 0 ] || reopen_queue
}

# Appelle /up par le vrai Apache (HTTPS), sans passer par le DNS.
site_is_healthy() {
    local attempt
    for attempt in $(seq 1 "$HEALTH_ATTEMPTS"); do
        if curl -fsS --max-time 10 --resolve "$HOST:443:127.0.0.1" "https://$HOST/up" 2>/dev/null \
            | grep -q '"status":"ok"'; then
            return 0
        fi
        sleep "$HEALTH_DELAY_SECONDS"
    done

    return 1
}

prune_old_releases() {
    local active release count=0
    active="$(current_release)"
    # De la plus récente à la plus ancienne : on garde les KEEP_RELEASES premières.
    while IFS= read -r release; do
        count=$((count + 1))
        if [ "$count" -gt "$KEEP_RELEASES" ] && [ "$release" != "$active" ]; then
            log "Suppression de l'ancienne version $(basename "$release")"
            rm -rf -- "$release"
        fi
    done < <(list_releases | sort -r)
}

deploy() {
    local sha="${1:-}"
    [[ "$sha" =~ ^[0-9a-f]{40}$ ]] || fail "identifiant de commit invalide"

    local previous release
    release="$APP_ROOT/releases/$(date -u +%Y%m%d%H%M%S)-${sha:0:7}"
    previous="$(current_release)"

    # Tant que la bascule n'a pas eu lieu, un échec efface la version à moitié installée.
    PENDING_RELEASE="$release"
    trap on_exit EXIT

    log "Réception de la version ${sha:0:7}"
    mkdir -p "$release"
    tar -xzf - -C "$release"
    [ -f "$release/artisan" ] || fail "l'archive ne contient pas l'application"
    [ -f "$release/public/build/manifest.json" ] || fail "les fichiers front compilés manquent"

    # Éléments partagés entre toutes les versions : .env et storage/.
    ln -sfn "$APP_ROOT/shared/.env" "$release/.env"
    rm -rf -- "$release/storage"
    ln -sfn "$APP_ROOT/shared/storage" "$release/storage"
    mkdir -p "$release/bootstrap/cache"

    cd "$release"
    log "Installation des dépendances PHP"
    composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction --no-progress

    log "Migrations"
    php artisan migrate --force --no-interaction

    log "Mise en cache de la configuration, des routes, des vues et des événements"
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
    php artisan event:cache --no-interaction

    log "Bascule vers la nouvelle version"
    switch_to "$release"
    PENDING_RELEASE=""
    refresh_runtime drain

    if site_is_healthy; then
        log "Le site répond : version ${sha:0:7} en ligne"
        prune_old_releases
        return 0
    fi

    log "Le site ne répond pas après la bascule"
    if [ -n "$previous" ] && [ -f "$previous/artisan" ]; then
        log "Retour automatique à $(basename "$previous")"
        switch_to "$previous"
        refresh_runtime
    fi
    fail "déploiement annulé : /up ne répond pas"
}

rollback() {
    local active target="" release
    active="$(current_release)"
    while IFS= read -r release; do
        [ "$release" = "$active" ] && break
        target="$release"
    done < <(list_releases)
    [ -n "$target" ] || fail "aucune version précédente à restaurer"

    log "Retour à $(basename "$target") (les migrations déjà appliquées ne sont pas annulées)"
    switch_to "$target"
    refresh_runtime
    site_is_healthy || fail "le site ne répond pas après le retour en arrière"
    log "Retour en arrière terminé"
}

show_releases() {
    local active release
    active="$(current_release)"
    while IFS= read -r release; do
        if [ "$release" = "$active" ]; then
            printf '* %s (active)\n' "$(basename "$release")"
        else
            printf '  %s\n' "$(basename "$release")"
        fi
    done < <(list_releases)
}

exec 9>"$APP_ROOT/.deploy.lock"
flock -n 9 || fail "un autre déploiement est en cours"

read -r -a command_line <<<"${SSH_ORIGINAL_COMMAND:-$*}"
case "${command_line[0]:-}" in
    deploy) deploy "${command_line[1]:-}" ;;
    rollback) rollback ;;
    releases) show_releases ;;
    *) fail "action inconnue (deploy <sha> | rollback | releases)" ;;
esac
