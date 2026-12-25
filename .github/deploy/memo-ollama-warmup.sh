#!/bin/sh
# Préchauffage d'Ollama pour Mémo_PME (tâche 18.1), lancé par memo-ollama-warmup.service après chaque
# démarrage d'Ollama : charge le modèle du chat et celui des embeddings (keep_alive -1), pour que la
# première question après un redémarrage ne paie pas le chargement (environ 8 s avec llama3.2).
# Les modèles viennent du .env de production (LLM_MODEL, EMBED_MODEL) : changer de modèle ne demande
# aucune modification ici. Installé par root dans /usr/local/bin/memo-ollama-warmup (docs/deploy.md).
set -u

ENV_FILE=${MEMO_ENV_FILE:-/var/www/memo_pme/shared/.env}
URL=${OLLAMA_URL:-http://127.0.0.1:11434}
WAIT_SECONDS=${OLLAMA_WAIT_SECONDS:-60}

read_env() {
    grep -m1 "^$1=" "$ENV_FILE" 2>/dev/null | cut -d= -f2- | tr -d '"'"'"
}

# Le nom part dans du JSON : seuls les caractères d'un nom de modèle Ollama sont acceptés.
check_name() {
    if ! printf '%s' "$1" | grep -Eq '^[A-Za-z0-9._:/-]+$'; then
        echo "memo-ollama-warmup : nom de modèle invalide dans $ENV_FILE ($2)" >&2
        exit 1
    fi
}

llm=""
embed=""
[ "$(read_env LLM_PROVIDER)" = "ollama" ] && llm=$(read_env LLM_MODEL)
[ "$(read_env EMBED_PROVIDER)" = "ollama" ] && embed=$(read_env EMBED_MODEL)
[ -n "$llm" ] && check_name "$llm" LLM_MODEL

# Même taille de contexte que l'application (LLM_CONTEXT_TOKENS, config/ai.php) : sinon la première
# question rechargerait le modèle avec un autre num_ctx. Absente, mal écrite ou hors bornes : 4096,
# comme dans l'application.
context=$(read_env LLM_CONTEXT_TOKENS)
if ! printf '%s' "$context" | grep -Eq '^[1-9][0-9]{3,5}$' || [ "$context" -lt 1024 ] || [ "$context" -gt 131072 ]; then
    context=4096
fi
[ -n "$embed" ] && check_name "$embed" EMBED_MODEL

if [ -z "$llm" ] && [ -z "$embed" ]; then
    echo "memo-ollama-warmup : aucun modèle servi par Ollama, rien à préchauffer"
    exit 0
fi

waited=0
until curl -sf --max-time 2 "$URL/api/version" > /dev/null 2>&1; do
    waited=$((waited + 1))
    if [ "$waited" -ge "$WAIT_SECONDS" ]; then
        echo "memo-ollama-warmup : Ollama ne répond pas sur $URL" >&2
        exit 1
    fi
    sleep 1
done

status=0

if [ -n "$embed" ]; then
    curl -sf --max-time 120 "$URL/api/embed" -d "{\"model\":\"$embed\",\"input\":\"préchauffage\",\"keep_alive\":-1}" > /dev/null \
        && echo "memo-ollama-warmup : $embed chargé" \
        || { echo "memo-ollama-warmup : échec du chargement de $embed" >&2; status=1; }
fi

if [ -n "$llm" ]; then
    curl -sf --max-time 180 "$URL/api/generate" -d "{\"model\":\"$llm\",\"keep_alive\":-1,\"options\":{\"num_ctx\":$context}}" > /dev/null \
        && echo "memo-ollama-warmup : $llm chargé (num_ctx $context)" \
        || { echo "memo-ollama-warmup : échec du chargement de $llm" >&2; status=1; }
fi

exit $status
