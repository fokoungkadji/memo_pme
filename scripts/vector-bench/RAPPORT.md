# Banc d'essai de la recherche vectorielle (tâche 19.3)

Mesures faites le 24/12/2026 sur le poste de développement (Intel Core Ultra 5 225U, 14 cœurs, SSD), dans deux
serveurs jetables : **MariaDB 11.8.10** (même version majeure que la production et la CI, conteneur Docker) et
MariaDB 13.1.2 (serveur local). Les temps de la VM (4 vCPU partagés avec Ollama) seront plus élevés, mais
l'ordre entre stratégies et le rappel ne dépendent pas de la machine.

## Méthode

- **Données synthétiques uniquement** (`bench.php`) : vecteurs normalisés de 768 dimensions. Chaque « document »
  a un centre tiré au hasard ; ses 80 morceaux sont ce centre plus du bruit, puis normalisés. Aucun texte réel.
- **Comptes** : 20 comptes. Le compte 1 n'a que **6 morceaux** ; les autres se partagent le reste selon une loi
  de Zipf : à 50 000 morceaux, le plus gros compte en a 14 092, le plus petit des autres 750 environ.
- **Index** : `VECTOR INDEX … M=6 DISTANCE=cosine` (le réglage actuel de `document_chunks`), créé APRÈS
  l'insertion, puis 200 morceaux insérés avec l'index en place (coût d'une écriture). Même chose avec M=16.
- **Questions** (30 par groupe, k = 4 et 10) :
  - `propre` : un compte au hasard, question proche d'un de ses morceaux ;
  - `gros` : le plus gros compte, question proche d'un de ses morceaux ;
  - `petit` : le compte de 6 morceaux, question proche des documents du plus gros compte (le cas le plus dur :
    tous les voisins globaux appartiennent à quelqu'un d'autre) ;
  - `moyen-étranger` : un compte moyen, même question proche des documents du plus gros compte.
- **Vérité** : les k plus proches voisins exacts du compte (recherche complète, `IGNORE INDEX`).
  **Rappel** = part des vrais voisins retrouvés. **Courtes** = recherches qui renvoient moins de
  min(k, morceaux du compte) résultats.
- **Stratégies** :
  - **A**, exacte filtrée : `WHERE user_id = ? ORDER BY VEC_DISTANCE_COSINE(...) LIMIT k` avec `IGNORE INDEX` sur
    l'index vectoriel (lecture par l'index `user_id`, toutes les distances du compte) ;
  - **B**, même requête sans indication : l'optimiseur choisit (avec `mhnsw_ef_search` = 20 et 100) ;
  - **C**, index d'abord : les N plus proches de TOUS les comptes par l'index (N = 50, 200, 1 000), puis filtre ;
  - **D**, index seul sans filtre (tous les comptes mélangés, jamais utilisable par l'application) : qualité de
    l'index lui-même, à titre de référence.
- **Plans** : `ANALYZE` (la requête est exécutée, `r_rows` donne les lignes vraiment lues), pas seulement `EXPLAIN`.

Rejouer (MariaDB 11.8 jetable) :

```bash
docker run -d --name memo-vec-bench --network host -e MARIADB_ROOT_PASSWORD=bench -e MARIADB_DATABASE=bench_vectors \
  mariadb:11.8 --port=3311 --bind-address=127.0.0.1
BENCH_DB_PORT=3311 BENCH_DB_USER=root BENCH_DB_PASSWORD=bench BENCH_DB_NAME=bench_vectors \
  php -d memory_limit=4G scripts/vector-bench/bench.php --label=mariadb-11.8-m6
php scripts/vector-bench/report.php > tableaux.md
docker rm -f memo-vec-bench
```

Le banc refuse toute base dont le nom ne commence pas par `test_` ou `bench_`, et supprime sa table à la fin.
Durée : environ 20 minutes par configuration (1 000, 10 000 et 50 000 morceaux).

## Décision

| | Choix | Raison |
|---|---|---|
| Distance | **Cosinus** (`VEC_DISTANCE_COSINE`) | Celle de l'index existant. Les vecteurs de `nomic-embed-text` sont normalisés (norme 1,0000 mesurée sur de vrais embeddings Ollama) : cosinus et euclidienne donnent le même ordre ; le cosinus reste juste si un autre modèle ne normalise pas. |
| Recherche de l'application | **A : exacte, filtrée par `user_id`, sans l'index vectoriel** (`App\Services\Rag\VectorSearch`) | Seule stratégie à 100 % de rappel, sans jamais rendre moins de résultats que possible, dans tous les cas et à tous les volumes. Assez rapide pour une PME (tableau ci-dessous). |
| Index vectoriel | **Gardé tel quel** (M=6, cosinus, créé à la tâche 5) | Bonus du cahier des charges, prêt pour une recherche globale ou un très gros compte. M=16 améliore le rappel de l'index seul mais rend la création 9 fois plus lente et chaque écriture 5 fois plus lente à 50 000 morceaux, pour une stratégie que l'application n'utilise pas. Aucune migration. |
| Vecteur de la question | **Lu une fois dans une variable de session** (`SET @v = VEC_FromText(?)`, valeur liée) | Écrit `VEC_DISTANCE_COSINE(embedding, VEC_FromText(?))`, MariaDB relit le JSON pour CHAQUE ligne : 186 ms pour 5 000 morceaux, contre 9 ms avec la variable (11.8 et 13.1). La variable est remise à NULL après la recherche. L'index fonctionne aussi avec une variable (vérifié par `ANALYZE`). |

## Résultats essentiels (MariaDB 11.8, M=6, k = 4)

Médiane / p95 en ms, rappel, recherches courtes.

| Volume | A exacte : compte au hasard | A exacte : plus gros compte | A exacte : compte de 6 morceaux | B optimiseur : plus gros compte | C 1 000 candidats : compte de 6 morceaux |
|---|---|---|---|---|---|
| 1 000 (plus gros compte : 280) | 0,3 / 0,5 ms, 100 % | 2,7 / 4,4 ms, 100 % | 0,3 / 0,3 ms, 100 % | 3,2 / 4,4 ms, **18 %**, 14 courtes | 1,8 / 9,1 ms, 100 % |
| 10 000 (plus gros : 2 817) | 3,6 / 7,4 ms, 100 % | 10,4 / 17,7 ms, 100 % | 0,3 / 0,3 ms, 100 % | 1,7 / 3,6 ms, **19 %**, 11 courtes | 12,5 / 20,9 ms, **0 %**, 30 courtes |
| 50 000 (plus gros : 14 092) | 16,9 / 106 ms, 100 % | **143 / 229 ms**, 100 % | 1,8 / 2,2 ms, 100 % | 8,2 / 28,7 ms, **13 %**, 2 courtes | 118 / 151 ms, **0 %**, 30 courtes |

Ce que montrent les plans (`ANALYZE`) :

- **B n'est pas sûr** : pour un petit compte, l'optimiseur lit l'index `user_id` (exact) ; pour un gros compte, il
  passe de lui-même par l'index vectoriel, puis écarte les morceaux des autres. Il rend alors de mauvais voisins
  (rappel 13 à 19 %) et parfois moins de k résultats. Le choix dépend des statistiques de la table : on ne peut pas
  compter dessus. `EXPLAIN` seul ne le montre pas toujours, `ANALYZE` oui.
- **C ne marche pas pour un petit compte** : parmi les 1 000 plus proches de tous les comptes, il n'y a souvent
  aucun des 6 morceaux du compte (0 résultat pour 30 questions sur 30 à 10 000 et 50 000 morceaux), et augmenter N
  rend C plus lent que A sans le rendre fiable.
- **L'index seul (D) a un rappel faible sur ces données** (5 à 44 % à M=6, 36 à 100 % à M=16, pour k = 4) : les morceaux d'un
  même document sont presque à égale distance de la question, ce qui est le cas difficile d'un index HNSW. Des
  embeddings réels, plus structurés, donneraient sans doute un meilleur rappel ; cela ne change rien pour
  l'application, qui ne s'en sert pas.
- **Coût de l'index à l'écriture** (M=6) : 1,0 à 1,5 ms par morceau inséré avec l'index, soit moins de 0,2 s pour
  un document de 80 morceaux, négligeable devant le calcul des embeddings (1 à 18 s par lot de 4 sur la VM).
  Création de l'index : 0,2 s à 1 000 morceaux, 1,2 s à 10 000, 11 s à 50 000 (M=16 : 0,5 s, 7,9 s, 100 s).
  La table de production est vide aujourd'hui.

## Quand l'index deviendrait utile

La recherche exacte lit tous les morceaux du compte : son temps croît avec le compte, pas avec la table.
Environ 10 µs par morceau sur ce poste : 14 000 morceaux (≈ 175 documents de 30 000 caractères) donnent
≈ 150 ms, soit 1 % du temps d'une réponse du modèle (18 à 29 s sur la VM). Elle reste raisonnable jusqu'à
environ 100 000 morceaux par compte (≈ 1 s, sans doute 2 à 3 s sur la VM).

Au-delà, ou pour une recherche qui ne filtre pas par compte, l'index servirait, à condition de :

- chercher beaucoup de candidats (N grand, `mhnsw_ef_search` relevé) puis filtrer, et compléter par une
  recherche exacte si le filtre en garde moins de k ;
- ou séparer les comptes (une table ou une partition par gros compte), car un index HNSW de MariaDB ne sait pas
  filtrer pendant sa recherche.

## Écarts entre 11.8 (production) et 13.1 (local)

Mêmes conclusions : A est exacte partout et B passe par l'index vectoriel pour le gros compte dans les deux
versions. 13.1 a un meilleur rappel de l'index seul (14 à 86 % contre 5 à 44 %) et crée l'index 2 fois plus
lentement à 50 000 morceaux (22 s). Les tests tournent en 13.1 en local et en 11.8 en CI : les résultats de
la recherche exacte sont identiques dans les deux.

## Vérification réelle (base de développement, Ollama local)

Un livret d'accueil fictif (6 sections, 1 787 caractères) déposé puis indexé par `nomic-embed-text` (6 morceaux,
1,9 s), puis quatre questions embeddées avec le préfixe `search_query:` (≈ 55 ms chacune) et passées à
`VectorSearch` (4 à 6 ms) :

| Question | Premier morceau trouvé | Distance |
|---|---|---|
| Combien de temps dure la pause de midi ? | 2. HORAIRES ET PAUSES | 0,268 |
| Que faire si une machine tombe en panne ? | 3. SÉCURITÉ À L'ATELIER | 0,346 |
| Quel est le délai pour renvoyer une pièce défectueuse ? | 5. GARANTIE ET RETOURS | 0,343 |
| Jusqu'à combien est remboursé un déjeuner avec un client ? | 5. GARANTIE ET RETOURS (6. NOTES DE FRAIS absente des 3 premiers) | 0,328 |

Trois questions sur quatre trouvent la bonne section en premier. La quatrième montre la limite de
`nomic-embed-text` en français (« déjeuner avec un client » contre « repas d'affaires ») : à suivre à la
tâche 20 (`RAG_TOP_K`, reformulation, ou un modèle d'embeddings multilingue). La recherche elle-même est
exacte : elle rend bien les morceaux les plus proches pour ce modèle.

## Annexe : tableaux complets (MariaDB 11.8, M=6)

Produits par `php scripts/vector-bench/report.php scripts/vector-bench/results/mariadb-11.8-m6.jsonl`.
Les résultats bruts (`results/`, non versionnés) contiennent aussi M=16 et MariaDB 13.1.

### mariadb-11.8-m6 : 1 000 morceaux (MariaDB 11.8.10-MariaDB-ubu2404)

20 comptes (de 6 à 280 morceaux). Insertion sans index : 0.7 s ; création de l'index : 0.2 s ; une écriture avec index : 1.04 ms par morceau.

k = 4 : médiane / p95 en ms, rappel, recherches avec moins de résultats que possible

| Stratégie | propre | gros | petit | moyen-étranger |
|---|---|---|---|---|
| A exacte filtrée (IGNORE INDEX) | 0,3 / 0,5 ms, 100 % | 2,7 / 4,4 ms, 100 % | 0,3 / 0,3 ms, 100 % | 2,0 / 2,2 ms, 100 % |
| B optimiseur + WHERE user_id, ef=20 | 0,3 / 0,5 ms, 98 % | 3,2 / 4,4 ms, 18 %, **14 courtes** | 0,3 / 0,3 ms, 100 % | 0,8 / 1,5 ms, 100 % |
| B optimiseur + WHERE user_id, ef=100 | 0,3 / 0,5 ms, 98 % | 2,3 / 5,9 ms, 22 %, **4 courtes** | 0,3 / 0,3 ms, 100 % | 0,3 / 0,3 ms, 100 % |
| C index (50 candidats) puis filtre | 0,4 / 0,5 ms, 50 %, **4 courtes** | 2,5 / 2,8 ms, 18 %, **19 courtes** | 0,4 / 0,5 ms, 0 %, **30 courtes** | 0,4 / 0,5 ms, 2 %, **30 courtes** |
| C index (200 candidats) puis filtre | 0,7 / 0,8 ms, 61 %, **1 courtes** | 2,2 / 4,3 ms, 28 %, **10 courtes** | 0,7 / 0,8 ms, 0 %, **30 courtes** | 2,4 / 4,0 ms, 5 %, **29 courtes** |
| C index (1000 candidats) puis filtre | 1,9 / 8,5 ms, 73 % | 1,8 / 2,5 ms, 81 % | 1,8 / 9,1 ms, 100 % | 8,4 / 11,7 ms, 80 % |
| D index seul, sans filtre (référence) | 1,4 / 1,8 ms, 44 % | 0,3 / 0,3 ms, 18 % | 1,0 / 1,9 ms, 23 % | 1,9 / 3,1 ms, 30 % |

k = 10 : médiane / p95 en ms, rappel, recherches avec moins de résultats que possible

| Stratégie | propre | gros | petit | moyen-étranger |
|---|---|---|---|---|
| A exacte filtrée (IGNORE INDEX) | 2,0 / 3,2 ms, 100 % | 1,2 / 2,2 ms, 100 % | 1,8 / 2,1 ms, 100 % | 0,3 / 0,3 ms, 100 % |
| B optimiseur + WHERE user_id, ef=20 | 1,8 / 2,2 ms, 98 % | 1,2 / 2,4 ms, 19 %, **15 courtes** | 1,5 / 2,1 ms, 100 % | 0,3 / 0,3 ms, 100 % |
| B optimiseur + WHERE user_id, ef=100 | 2,0 / 2,6 ms, 98 % | 1,1 / 2,6 ms, 23 %, **3 courtes** | 0,6 / 1,9 ms, 100 % | 0,3 / 0,3 ms, 100 % |
| C index (50 candidats) puis filtre | 2,3 / 2,6 ms, 56 %, **10 courtes** | 2,4 / 3,3 ms, 19 %, **19 courtes** | 2,3 / 2,7 ms, 0 %, **30 courtes** | 0,4 / 0,5 ms, 2 %, **30 courtes** |
| C index (200 candidats) puis filtre | 3,1 / 5,6 ms, 67 %, **5 courtes** | 3,7 / 4,9 ms, 30 %, **10 courtes** | 2,8 / 3,9 ms, 0 %, **30 courtes** | 0,7 / 0,7 ms, 7 %, **30 courtes** |
| C index (1000 candidats) puis filtre | 2,7 / 9,3 ms, 79 %, **1 courtes** | 2,3 / 9,3 ms, 80 % | 2,6 / 9,6 ms, 100 % | 3,6 / 9,1 ms, 83 % |
| D index seul, sans filtre (référence) | 1,8 / 2,2 ms, 49 % | 0,3 / 0,5 ms, 19 % | 0,8 / 1,2 ms, 24 % | 1,6 / 2,2 ms, 26 % |

Plans réels (ANALYZE), question du petit compte puis du plus gros :

| Cas | Index utilisé | Lignes lues (r_rows) |
|---|---|---|
| petit : A exacte filtrée (IGNORE INDEX) | bench_vector_chunks_user_id | 4.00 |
| petit : B optimiseur + WHERE user_id, ef=20 | bench_vector_chunks_user_id | 4.00 |
| petit : C index (50 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 50.00 puis 0.00 |
| petit : C index (200 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 200.00 puis 0.00 |
| petit : C index (1000 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 794.00 puis 4.00 |
| gros : A exacte filtrée (IGNORE INDEX) | bench_vector_chunks_user_id | 4.00 |
| gros : B optimiseur + WHERE user_id, ef=20 | bench_vector_chunks_embedding | 4.00 |
| gros : C index (50 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 50.00 puis 4.00 |
| gros : C index (200 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 200.00 puis 4.00 |
| gros : C index (1000 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 791.00 puis 4.00 |

### mariadb-11.8-m6 : 10 000 morceaux (MariaDB 11.8.10-MariaDB-ubu2404)

20 comptes (de 6 à 2817 morceaux). Insertion sans index : 6.9 s ; création de l'index : 1.2 s ; une écriture avec index : 0.91 ms par morceau.

k = 4 : médiane / p95 en ms, rappel, recherches avec moins de résultats que possible

| Stratégie | propre | gros | petit | moyen-étranger |
|---|---|---|---|---|
| A exacte filtrée (IGNORE INDEX) | 3,6 / 7,4 ms, 100 % | 10,4 / 17,7 ms, 100 % | 0,3 / 0,3 ms, 100 % | 2,8 / 3,5 ms, 100 % |
| B optimiseur + WHERE user_id, ef=20 | 2,2 / 6,5 ms, 49 %, **11 courtes** | 1,7 / 3,6 ms, 19 %, **11 courtes** | 0,3 / 2,2 ms, 100 % | 3,0 / 6,8 ms, 2 %, **26 courtes** |
| B optimiseur + WHERE user_id, ef=100 | 2,3 / 17,1 ms, 49 %, **5 courtes** | 2,4 / 9,3 ms, 28 %, **2 courtes** | 1,8 / 2,3 ms, 100 % | 7,2 / 24,2 ms, 2 %, **19 courtes** |
| C index (50 candidats) puis filtre | 2,5 / 3,8 ms, 23 %, **13 courtes** | 0,8 / 1,2 ms, 19 %, **17 courtes** | 2,2 / 3,1 ms, 0 %, **30 courtes** | 0,7 / 2,3 ms, 2 %, **26 courtes** |
| C index (200 candidats) puis filtre | 4,5 / 8,3 ms, 23 %, **8 courtes** | 2,4 / 4,1 ms, 40 %, **2 courtes** | 2,4 / 7,2 ms, 0 %, **30 courtes** | 5,0 / 7,5 ms, 4 %, **24 courtes** |
| C index (1000 candidats) puis filtre | 9,7 / 24,8 ms, 38 %, **4 courtes** | 8,3 / 25,2 ms, 61 %, **1 courtes** | 12,5 / 20,9 ms, 0 %, **30 courtes** | 14,3 / 25,0 ms, 15 %, **9 courtes** |
| D index seul, sans filtre (référence) | 1,8 / 3,2 ms, 23 % | 0,3 / 0,5 ms, 19 % | 2,5 / 4,0 ms, 14 % | 2,0 / 2,9 ms, 15 % |

k = 10 : médiane / p95 en ms, rappel, recherches avec moins de résultats que possible

| Stratégie | propre | gros | petit | moyen-étranger |
|---|---|---|---|---|
| A exacte filtrée (IGNORE INDEX) | 2,6 / 7,6 ms, 100 % | 6,2 / 19,7 ms, 100 % | 0,3 / 0,3 ms, 100 % | 3,4 / 4,1 ms, 100 % |
| B optimiseur + WHERE user_id, ef=20 | 1,4 / 5,0 ms, 62 %, **9 courtes** | 3,2 / 6,3 ms, 20 %, **8 courtes** | 0,3 / 0,3 ms, 100 % | 2,3 / 4,0 ms, 100 % |
| B optimiseur + WHERE user_id, ef=100 | 0,8 / 10,5 ms, 62 %, **1 courtes** | 3,5 / 8,2 ms, 28 %, **1 courtes** | 0,3 / 0,4 ms, 100 % | 0,6 / 0,7 ms, 100 % |
| C index (50 candidats) puis filtre | 0,5 / 0,7 ms, 24 %, **15 courtes** | 2,4 / 3,9 ms, 20 %, **17 courtes** | 0,5 / 0,7 ms, 0 %, **30 courtes** | 0,5 / 2,6 ms, 1 %, **29 courtes** |
| C index (200 candidats) puis filtre | 1,2 / 2,2 ms, 28 %, **11 courtes** | 2,9 / 6,5 ms, 40 %, **2 courtes** | 1,4 / 2,3 ms, 0 %, **30 courtes** | 1,4 / 2,1 ms, 4 %, **28 courtes** |
| C index (1000 candidats) puis filtre | 5,3 / 8,6 ms, 45 %, **3 courtes** | 6,5 / 14,3 ms, 61 %, **1 courtes** | 6,3 / 11,7 ms, 0 %, **30 courtes** | 6,3 / 12,8 ms, 15 %, **19 courtes** |
| D index seul, sans filtre (référence) | 0,4 / 0,5 ms, 24 % | 0,4 / 0,5 ms, 20 % | 2,2 / 3,2 ms, 12 % | 0,6 / 0,9 ms, 14 % |

Plans réels (ANALYZE), question du petit compte puis du plus gros :

| Cas | Index utilisé | Lignes lues (r_rows) |
|---|---|---|
| petit : A exacte filtrée (IGNORE INDEX) | bench_vector_chunks_user_id | 4.00 |
| petit : B optimiseur + WHERE user_id, ef=20 | bench_vector_chunks_user_id | 4.00 |
| petit : C index (50 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 50.00 puis 0.00 |
| petit : C index (200 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 200.00 puis 0.00 |
| petit : C index (1000 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 1000.00 puis 0.00 |
| gros : A exacte filtrée (IGNORE INDEX) | bench_vector_chunks_user_id | 4.00 |
| gros : B optimiseur + WHERE user_id, ef=20 | bench_vector_chunks_embedding | 144.00 |
| gros : C index (50 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 50.00 puis 0.00 |
| gros : C index (200 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 200.00 puis 4.00 |
| gros : C index (1000 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 1000.00 puis 4.00 |

### mariadb-11.8-m6 : 50 000 morceaux (MariaDB 11.8.10-MariaDB-ubu2404)

20 comptes (de 6 à 14092 morceaux). Insertion sans index : 38.2 s ; création de l'index : 11.2 s ; une écriture avec index : 1.50 ms par morceau.

k = 4 : médiane / p95 en ms, rappel, recherches avec moins de résultats que possible

| Stratégie | propre | gros | petit | moyen-étranger |
|---|---|---|---|---|
| A exacte filtrée (IGNORE INDEX) | 16,9 / 106,1 ms, 100 % | 142,9 / 228,8 ms, 100 % | 1,8 / 2,2 ms, 100 % | 2,8 / 10,8 ms, 100 % |
| B optimiseur + WHERE user_id, ef=20 | 9,9 / 46,4 ms, 23 %, **12 courtes** | 8,2 / 28,7 ms, 13 %, **2 courtes** | 1,0 / 1,5 ms, 100 % | 33,5 / 52,2 ms, 3 %, **18 courtes** |
| B optimiseur + WHERE user_id, ef=100 | 8,1 / 125,9 ms, 29 %, **1 courtes** | 10,2 / 23,7 ms, 13 % | 1,7 / 2,1 ms, 100 % | 126,3 / 249,1 ms, 4 %, **5 courtes** |
| C index (50 candidats) puis filtre | 8,2 / 14,1 ms, 16 %, **16 courtes** | 8,2 / 13,8 ms, 13 %, **10 courtes** | 8,3 / 13,5 ms, 0 %, **30 courtes** | 7,7 / 12,6 ms, 2 %, **27 courtes** |
| C index (200 candidats) puis filtre | 22,3 / 36,5 ms, 20 %, **10 courtes** | 29,3 / 40,7 ms, 23 % | 26,3 / 39,5 ms, 0 %, **30 courtes** | 27,8 / 40,9 ms, 5 %, **22 courtes** |
| C index (1000 candidats) puis filtre | 98,9 / 149,3 ms, 24 %, **3 courtes** | 124,6 / 186,9 ms, 38 % | 117,8 / 151,3 ms, 0 %, **30 courtes** | 120,8 / 173,7 ms, 13 %, **5 courtes** |
| D index seul, sans filtre (référence) | 3,9 / 6,9 ms, 11 % | 3,9 / 8,2 ms, 13 % | 3,1 / 5,1 ms, 5 % | 3,0 / 6,6 ms, 5 % |

k = 10 : médiane / p95 en ms, rappel, recherches avec moins de résultats que possible

| Stratégie | propre | gros | petit | moyen-étranger |
|---|---|---|---|---|
| A exacte filtrée (IGNORE INDEX) | 18,1 / 82,1 ms, 100 % | 150,0 / 174,9 ms, 100 % | 1,6 / 2,9 ms, 100 % | 2,4 / 9,7 ms, 100 % |
| B optimiseur + WHERE user_id, ef=20 | 15,8 / 46,6 ms, 19 %, **13 courtes** | 8,3 / 21,9 ms, 11 % | 1,1 / 2,2 ms, 100 % | 39,8 / 62,6 ms, 1 %, **23 courtes** |
| B optimiseur + WHERE user_id, ef=100 | 11,0 / 179,1 ms, 27 %, **2 courtes** | 10,2 / 23,6 ms, 16 % | 1,1 / 2,5 ms, 100 % | 123,8 / 207,1 ms, 2 %, **11 courtes** |
| C index (50 candidats) puis filtre | 8,8 / 15,9 ms, 11 %, **18 courtes** | 6,3 / 11,6 ms, 11 %, **10 courtes** | 9,3 / 16,1 ms, 0 %, **30 courtes** | 8,3 / 13,4 ms, 1 %, **29 courtes** |
| C index (200 candidats) puis filtre | 26,8 / 40,1 ms, 17 %, **14 courtes** | 26,6 / 35,3 ms, 21 %, **1 courtes** | 26,4 / 45,0 ms, 0 %, **30 courtes** | 28,7 / 39,6 ms, 4 %, **25 courtes** |
| C index (1000 candidats) puis filtre | 118,8 / 158,0 ms, 22 %, **7 courtes** | 119,4 / 175,3 ms, 33 % | 117,5 / 166,9 ms, 0 %, **30 courtes** | 118,7 / 163,9 ms, 9 %, **14 courtes** |
| D index seul, sans filtre (référence) | 4,7 / 7,0 ms, 8 % | 6,0 / 9,1 ms, 11 % | 4,2 / 6,9 ms, 6 % | 3,1 / 7,0 ms, 4 % |

Plans réels (ANALYZE), question du petit compte puis du plus gros :

| Cas | Index utilisé | Lignes lues (r_rows) |
|---|---|---|
| petit : A exacte filtrée (IGNORE INDEX) | bench_vector_chunks_user_id | 4.00 |
| petit : B optimiseur + WHERE user_id, ef=20 | bench_vector_chunks_user_id | 4.00 |
| petit : C index (50 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 50.00 puis 0.00 |
| petit : C index (200 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 200.00 puis 0.00 |
| petit : C index (1000 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 1000.00 puis 0.00 |
| gros : A exacte filtrée (IGNORE INDEX) | bench_vector_chunks_user_id | 4.00 |
| gros : B optimiseur + WHERE user_id, ef=20 | bench_vector_chunks_embedding | 4.00 |
| gros : C index (50 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 50.00 puis 4.00 |
| gros : C index (200 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 200.00 puis 4.00 |
| gros : C index (1000 candidats) puis filtre | bench_vector_chunks_embedding puis aucun (tri) | 1000.00 puis 4.00 |

