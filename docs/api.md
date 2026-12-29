# API REST de Mémo_PME

L'API permet à un programme (script, outil interne, intégration) de lister,
déposer et supprimer ses documents, de lire son historique de requêtes IA et son
solde. Elle répond uniquement en JSON.

- Adresse de base : `https://bezout.fokoung-kadji.13h37.io/api/v1`
- Spécification OpenAPI 3.1 : [`openapi.yaml`](openapi.yaml) (tenue à jour par
  `tests/Feature/Api/OpenApiSpecTest.php` : une route absente de la spec fait échouer la CI)

Dans les exemples, remplacez `$TOKEN` par votre jeton :

```bash
export API=https://bezout.fokoung-kadji.13h37.io/api/v1
export TOKEN='12|memo_…'   # le jeton copié sur la page Profil
```

## 1. Créer un jeton

1. Connectez-vous, validez votre adresse email si ce n'est pas fait, puis ouvrez
   **Profil → Accès API**.
2. Donnez un nom au jeton (par exemple « Script de sauvegarde »).
3. Cochez ses droits :

   | Droit | Permet |
   |---|---|
   | `documents:read` | lister et lire ses documents |
   | `documents:write` | déposer et supprimer des documents |
   | `ai:read` | lire son historique de requêtes IA |

   `GET /me` ne demande aucun droit particulier.
4. Choisissez sa durée : 30 jours, 90 jours ou sans expiration.
5. Saisissez votre mot de passe actuel, puis **Créer le jeton**.
6. **Copiez le jeton tout de suite** : il n'est affiché qu'une fois. Seule son
   empreinte est enregistrée ; s'il est perdu, révoquez-le et créez-en un autre.

La même section liste vos jetons (nom, droits, dernière utilisation, expiration)
et permet d'en révoquer un. Un compte a au plus 10 jetons.

Un jeton cesse de fonctionner :

- quand il est révoqué ou qu'il expire ;
- quand vous changez votre mot de passe (tous vos jetons sont révoqués) ;
- quand votre compte est supprimé.

Un compte désactivé ou dont l'email n'est pas validé ne peut pas utiliser l'API (403).

## 2. Authentification

Chaque requête envoie le jeton dans l'en-tête `Authorization` :

```bash
curl -s "$API/me" -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"
```

Le cookie de session du site n'est **jamais** accepté par l'API : être connecté
dans le navigateur ne suffit pas.

## 3. Format des réponses

### Succès

Une ressource est dans `data` :

```json
{ "data": { "id": 12, "title": "Contrat de maintenance" } }
```

Une liste paginée a aussi `links` et `meta` :

```json
{
  "data": [ … ],
  "links": {
    "first": "https://…/api/v1/documents?page=1",
    "last": "https://…/api/v1/documents?page=3",
    "prev": null,
    "next": "https://…/api/v1/documents?page=2"
  },
  "meta": {
    "current_page": 1, "from": 1, "last_page": 3,
    "path": "https://…/api/v1/documents", "per_page": 15, "to": 15, "total": 38
  }
}
```

Pagination : `page` (défaut 1) et `per_page` (défaut 15, maximum 100). Les dates
sont en UTC, au format ISO 8601 (`2026-12-23T10:15:00Z`).

### Erreurs

Toutes les erreurs ont la même forme : un `message` en français et un `code`
stable, à utiliser dans vos programmes. Aucune trace ni détail technique n'est
renvoyé, même pour une erreur 500.

```json
{ "message": "Ressource introuvable.", "code": "not_found" }
```

Une erreur de validation (422) ajoute `errors`, avec les messages par champ :

```json
{
  "message": "Les données envoyées ne sont pas valides.",
  "code": "validation_failed",
  "errors": { "title": ["Le champ titre est obligatoire."] }
}
```

| Statut | `code` | Quand |
|---|---|---|
| 401 | `unauthenticated` | jeton absent, invalide, expiré ou révoqué |
| 403 | `account_inactive` | compte désactivé |
| 403 | `email_not_verified` | email du compte non validé |
| 403 | `missing_ability` | le jeton n'a pas le droit demandé par la route |
| 403 | `forbidden` | action refusée |
| 404 | `not_found` | adresse inconnue, ou document inexistant **ou appartenant à un autre compte** |
| 405 | `method_not_allowed` | méthode HTTP non prévue pour cette adresse (en-tête `Allow`) |
| 413 | `payload_too_large` | requête plus grosse que la limite du serveur |
| 422 | `validation_failed` | données invalides (voir `errors`) |
| 429 | `too_many_requests` | limite de débit atteinte (en-tête `Retry-After`) |
| 429 | `upload_limit` | trop de dépôts de documents dans l'heure, compté **avant la validation** (en-tête `Retry-After`) |
| 500 | `server_error` | erreur interne |
| 503 | `service_unavailable` | maintenance |
| autre | `http_error` | autre refus HTTP, rare (le statut de la réponse dit lequel) |

## 4. Limites de débit

- 60 requêtes par minute **par jeton** ;
- 120 requêtes par minute **par adresse IP**, tous jetons confondus (y compris
  les requêtes sans jeton valide) ;
- 20 dépôts de documents par heure et par compte, site et API confondus.

Les en-têtes `X-RateLimit-Limit` et `X-RateLimit-Remaining` (limite par jeton)
sont sur les réponses à un jeton accepté, y compris ses erreurs 403 `missing_ability`,
404 de document, 422 et 429. Ils manquent quand la requête s'arrête avant ce
décompte : 401 (jeton refusé), 403 `account_inactive` ou `email_not_verified`,
404 d'adresse inconnue et 405. Au-delà de la limite : 429, avec `Retry-After`
(en secondes).

La limite de dépôts est comptée **avant la validation** du fichier : une requête
refusée (422) compte aussi. C'est voulu : un programme qui enverrait sans fin des
fichiers invalides serait arrêté de la même façon. Au-delà de 20 dans l'heure, toute
requête `POST /documents`, valide ou non, reçoit 429 `upload_limit` :

```json
{ "message": "Trop de documents déposés. Réessayez dans 42 minutes.", "code": "upload_limit" }
```

## 5. Routes

### `GET /me` : mon compte et mon solde

```bash
curl -s "$API/me" -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"
```

```json
{
  "data": {
    "id": 42,
    "name": "Alice Martin",
    "email": "alice@example.test",
    "email_verified_at": "2026-12-01T09:12:44Z",
    "created_at": "2026-12-01T09:10:02Z",
    "credits": {
      "free_requests": 3,
      "subscription_requests": 0,
      "purchased": 40,
      "total": 43,
      "subscription_ends_at": null
    }
  }
}
```

`total` est le nombre de requêtes IA encore possibles (gratuites + abonnement +
crédits achetés).

### `GET /documents` : mes documents (droit `documents:read`)

Paramètres facultatifs : `search` (texte cherché dans le titre), `page`, `per_page`.
Les documents les plus récents viennent en premier.

```bash
curl -s "$API/documents?search=contrat&per_page=5" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"
```

```json
{
  "data": [
    {
      "id": 12,
      "title": "Contrat de maintenance",
      "description": null,
      "type": "pdf",
      "original_name": "contrat.pdf",
      "size_bytes": 48213,
      "document_date": { "date": "2026-03-09", "source": "text" },
      "extraction": {
        "status": "completed",
        "failure": null,
        "word_count": 1834,
        "extracted_at": "2026-12-23T10:15:07Z"
      },
      "created_at": "2026-12-23T10:15:00Z",
      "updated_at": "2026-12-23T10:15:07Z"
    }
  ],
  "links": { "first": "…", "last": "…", "prev": null, "next": null },
  "meta": { "current_page": 1, "from": 1, "last_page": 1, "path": "…", "per_page": 5, "to": 1, "total": 1 }
}
```

`extraction.status` : `pending` (en attente), `processing` (lecture en cours),
`completed` (texte prêt) ou `failed`. En cas d'échec, `extraction.failure` donne
la cause : `scanned_pdf`, `protected_pdf`, `corrupted`, `unsafe_archive`,
`no_text`, `too_much_text`, `timeout`, `resource_limit` ou `unknown`.

`document_date` (lecture seule) est la date du document que l'assistant reçoit avec
chaque extrait pour privilégier l'information la plus récente. `source` vaut `user`
(date saisie sur la page du document), `text` (date trouvée au début du texte) ou
`upload` (jour du dépôt, à défaut). Elle se modifie seulement sur le site.

Ni le texte extrait ni le chemin du fichier sur le serveur ne sont renvoyés.

### `GET /documents/{id}` : un document (droit `documents:read`)

```bash
curl -s "$API/documents/12" -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"
```

Réponse 200 : `{ "data": { … } }`, avec les mêmes champs qu'un élément de la liste.
Un document qui n'existe pas ou qui appartient à un autre compte répond 404 :

```json
{ "message": "Ressource introuvable.", "code": "not_found" }
```

### `POST /documents` : déposer un document (droit `documents:write`)

Envoi en `multipart/form-data` :

| Champ | Obligatoire | Règle |
|---|---|---|
| `file` | oui | TXT, PDF ou DOCX, 10 Mo au plus |
| `title` | oui | 255 caractères au plus |
| `description` | non | 2 000 caractères au plus |

Le type est reconnu à partir du **contenu** du fichier, et l'extension doit
correspondre : un fichier texte renommé en `.pdf` est refusé. L'extraction du
texte démarre aussitôt ; suivez-la avec `GET /documents/{id}`.

```bash
curl -s "$API/documents" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" \
  -F "file=@contrat.pdf" \
  --form-string "title=Contrat de maintenance" \
  --form-string "description=Version signée"
```

Réponse 201, avec l'en-tête `Location: https://…/api/v1/documents/13` :

```json
{
  "data": {
    "id": 13,
    "title": "Contrat de maintenance",
    "description": "Version signée",
    "type": "pdf",
    "original_name": "contrat.pdf",
    "size_bytes": 48213,
    "extraction": { "status": "pending", "failure": null, "word_count": null, "extracted_at": null },
    "created_at": "2026-12-23T10:20:00Z",
    "updated_at": "2026-12-23T10:20:00Z"
  }
}
```

Exemples de refus (422) :

```json
{
  "message": "Les données envoyées ne sont pas valides.",
  "code": "validation_failed",
  "errors": {
    "file": ["Le contenu de ce fichier ne correspond pas à son extension (c’est un fichier TXT). Renommez-le avec la bonne extension ou choisissez un autre fichier."]
  }
}
```

- autre format (image, tableur…) : « Ce format n’est pas autorisé : seuls les
  fichiers TXT, PDF et DOCX sont acceptés. » ;
- fichier trop gros : « Le fichier ne doit pas dépasser 10 Mo. » (ou 413 si la
  requête dépasse la limite du serveur web).

### `DELETE /documents/{id}` : supprimer un document (droit `documents:write`)

Supprime le document, son texte et son fichier.

```bash
curl -s -o /dev/null -w "%{http_code}\n" -X DELETE "$API/documents/13" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"
```

Réponse 204, sans contenu. 404 si le document n'existe pas ou appartient à un
autre compte.

### `GET /ai/history` : mon historique IA (droit `ai:read`)

Paramètres facultatifs : `page`, `per_page`. Les requêtes les plus récentes
viennent en premier. La liste est vide tant que l'assistant n'a reçu aucune question.

```bash
curl -s "$API/ai/history" -H "Authorization: Bearer $TOKEN" -H "Accept: application/json"
```

```json
{
  "data": [],
  "links": { "first": "https://…/api/v1/ai/history?page=1", "last": "https://…/api/v1/ai/history?page=1", "prev": null, "next": null },
  "meta": { "current_page": 1, "from": null, "last_page": 1, "path": "https://…/api/v1/ai/history", "per_page": 15, "to": null, "total": 0 }
}
```

Un élément a la forme :

```json
{
  "id": 7,
  "model": "llama3.2",
  "status": "completed",
  "input_tokens": 1240,
  "output_tokens": 310,
  "estimated_cost": "0.000000",
  "cost_status": "computed",
  "currency": "EUR",
  "created_at": "2026-12-23T11:02:19Z"
}
```

`status` donne l'issue de la réponse :

| Valeur | Sens |
|---|---|
| `completed` | réponse complète |
| `interrupted` | interrompue par une erreur après les premiers mots (texte partiel gardé) |
| `failed` | échouée, ou réponse vide |
| `stopped` | arrêtée par l'utilisateur |
| `not_found` | « je ne trouve pas » : l'assistant n'a pas trouvé l'information dans les documents |

Une réponse `not_found` ne consomme pas de requête (elle est rendue) ; ses tokens restent comptés, car le
modèle a travaillé. Quand aucun document n'est prêt ou qu'aucun passage n'est trouvé, le modèle n'est pas
appelé : la question ne laisse alors aucune ligne dans cet historique. `status` vaut `null` pour une ligne
enregistrée avant l'existence des statuts.

`estimated_cost` est une chaîne (décimal exact, six chiffres après la virgule). `input_tokens`,
`output_tokens` et `estimated_cost` valent `null` quand la valeur n'est pas connue : les tokens
manquent si la réponse n'est pas allée au bout ; le coût manque aussi quand il n'est pas calculable (modèle sans prix, réponse sans texte, ligne enregistrée avant le calcul des coûts).
C'est une estimation du coût de la génération seulement (les embeddings ne sont pas comptés), voir `docs/ai.md` § 26.

`cost_status` dit d'où vient le coût, ou pourquoi il manque :

| Valeur | Sens | `estimated_cost` |
|---|---|---|
| `computed` | calculé avec les tokens lus dans la réponse du modèle | un montant |
| `estimated` | calculé avec des tokens estimés à partir du texte (réponse arrêtée ou coupée) | un montant |
| `no_price` | aucun prix pour ce modèle dans la grille | `null` |
| `no_tokens` | aucun token connu (échec, arrêt avant le premier mot) | `null` |
| `null` | coût pas encore calculé | `null` |

Un coût `null` ne vaut jamais « 0 € » : c'est un coût inconnu.

## 6. Journal d'activité

Ces actions sont inscrites dans le journal visible par l'administrateur :

- `api_token.created` et `api_token.revoked` (le nom et la valeur du jeton ne
  sont jamais enregistrés) ;
- `document.upload` et `document.delete`, les mêmes actions que sur le site,
  marquées **API** (colonne `channel` = `api`).
