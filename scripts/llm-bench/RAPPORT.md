# Banc d'essai du modèle de génération (tâche 18.1)

Mesures faites le 23/12/2026 sur la VM de production : 4 vCPU AMD EPYC (AVX2, sans AVX-512), sans GPU,
7,8 Go de RAM, 2 Go de swap, Ollama 0.40.25, modèles en Q4_K_M. Les embeddings restent sur
`nomic-embed-text` (768 dimensions) et ne sont pas concernés.

## Méthode

- **Corpus** (`corpus.php`) : 13 extraits fictifs d'une PME (frais, contrat de maintenance, devis, achats,
  congés, télétravail), chacun en version courte (150 à 375 caractères) et longue (730 à 1 040 caractères).
- **Prompt** (`bench.php`) : consigne système en français (répondre uniquement à partir des extraits, citer
  `[n]`, phrase exacte si l'information manque), extraits numérotés, question. 5 extraits longs ≈ 1 450 tokens,
  5 courts ≈ 650, 4 courts ≈ 560. Un numéro de demande différent à chaque appel empêche Ollama de réutiliser
  tout le prompt d'une répétition à l'autre (seule la consigne commune reste en cache, comme dans l'application).
- **Questions** (`scenarios.php`) : simple (préavis du contrat), à deux documents (le devis de 4 860 € HT
  dépasse le seuil de 3 000 € HT → validation écrite de Mme Odet et deux devis), sans réponse (prime de fin
  d'année). Extraits rangés du plus au moins pertinent ; avec 3 ou 4 extraits, on garde les premiers.
- **Mesures** : premier mot en streaming, total, chargement, vitesse de lecture du prompt et de génération
  (durées renvoyées par Ollama), taille du modèle chargé (`/api/ps`), mémoire du processus `llama-server`,
  RAM disponible minimale pendant la réponse, pages échangées avec le swap (`/proc/vmstat`).
  Température 0,2, graine 42, 320 tokens au plus.
- **Qualité**, notée à la main sur 8 par réponse : fidélité aux extraits (2), français (2), sources citées (2),
  réponse juste ou refus honnête (2). Inventer une réponse à la question sans réponse est éliminatoire.

Rejouer : copier `scripts/llm-bench/` sur la machine d'Ollama, puis par exemple
`php bench.php --model=llama3.2 --cold --repeat=2` et `php report.php results/*.jsonl`.

## Décision

| | Choix | Raison |
|---|---|---|
| Modèle (développement et démo) | `llama3.2` (3B) | Seul à citer ses sources, aucune invention sur 15 questions sans réponse, meilleur sur la question à deux documents. |
| Secours | `qwen2.5:1.5b` | Deux fois plus rapide, aucune invention non plus (15 sur 15) ; moins fiable sur le reste (voir plus bas). |
| Extraits | 4 courts (≈ 500 caractères), `RAG_TOP_K=4` | Premier mot ≈ 18 s, total ≈ 29 s (contre 54 s et 64 s avec 5 extraits longs), même qualité. |
| `num_thread`, `num_ctx` | Défauts (4 threads, 4096) | 3 threads : +40 % d'attente. 2048 : aucun gain de vitesse, risque de couper la consigne. |
| Flash attention | Défaut (déjà activée par Ollama 0.40) | Lecture du prompt ≈ 10 à 15 % plus rapide, ≈ 150 Mo de moins. |
| Cache KV | f16 (défaut) | q8_0 : ≈ 200 Mo de moins mais génération ≈ 20 % plus lente. |
| Service | `OLLAMA_MAX_LOADED_MODELS=2`, `OLLAMA_KEEP_ALIVE=-1`, préchauffage au démarrage | Avec 1 seul modèle, chaque embedding décharge le chat (+4 à 8 s par question). Les deux modèles occupent ≈ 3 Go ; il reste > 4 Go, sans swap. |

Réserve : les extraits courts de ce corpus contiennent toujours le fait cherché. Le découpage réel
(tâche 19, ≈ 500 caractères avec chevauchement) doit être vérifié sur de vrais documents.

## Qualité (note moyenne sur 8)

| Modèle | 5 longs | 4 longs | 3 longs | 5 courts | 4 courts | 3 courts | Remarques |
|---|---|---|---|---|---|---|---|
| llama3.2 | 7,0 | 7,7 | 7,0 | 7,7 | 7,3 | 7,3 | Cite `[1]`, `[2]` ; refuse toujours la question absente ; une fois « validé par le gérant » (faux) en 5 longs. |
| qwen2.5:1.5b | 6,0 | 5,7 | 5,7 | 6,3 | 6,0 | 6,0 | Presque jamais de citation ; recopie les extraits au lieu de conclure ; un faux refus (3 courts). |
| qwen2.5:3b | 6,0 | 6,0 | 6,0 | 6,0 | 5,0 | 6,7 | Aussi lent que llama3.2 ; refuse la question à deux documents dans 3 cas sur 6. |
| llama3.2:1b | 5,2 | — | — | — | — | — | Éliminé : invente une prime (« 1 000 € », « 2,50 € par jour de télétravail »). |
| gemma3:1b | éliminé | — | — | — | — | — | Éliminé : invente une prime de 150 € ; « oui, sans validation » à chaque fois. |

Phase 1 : 2 réponses par question ; phase 2 : 1 réponse par question et par combinaison.

## Vitesse (médianes, modèle déjà chargé)

| Modèle | Extraits | Premier mot | Total | Lecture | Génération | Mémoire |
|---|---|---|---|---|---|---|
| llama3.2 | 5 longs | 53,6 s | 64,5 s | 27 tok/s | 6,9 tok/s | 2,45 Go |
| llama3.2 | 5 courts | 21,7 s | 37,2 s | 30 tok/s | 6,0 tok/s | 2,45 Go |
| llama3.2 | **4 courts** | **17,9 s** | **28,6 s** | 32 tok/s | 6,6 tok/s | 2,45 Go |
| qwen2.5:1.5b | 5 longs | 22,2 s | 25,2 s | 66 tok/s | 16,8 tok/s | 1,12 Go |
| qwen2.5:1.5b | 4 courts | 9,8 s | 14,0 s | 57 tok/s | 12,8 tok/s | 1,12 Go |
| qwen2.5:3b | 5 longs | 48,3 s | 49,6 s | 30 tok/s | 8,1 tok/s | 2,07 Go |
| llama3.2:1b | 5 longs | 21,4 s | 27,4 s | 68 tok/s | 12,1 tok/s | 1,45 Go |
| gemma3:1b | 5 longs | 20,0 s | 26,2 s | 66 tok/s | 16,5 tok/s | 0,84 Go |

Le goulot est la lecture du prompt : la longueur des extraits compte plus que leur nombre.

## Réglages (5 extraits longs, premier mot)

| Réglage | llama3.2 | qwen2.5:1.5b |
|---|---|---|
| 2 / 3 / 4 threads | 94,8 / 73,9 / 52,0 s | 43,9 / 30,5 / 23,4 s |
| `num_ctx` 2048 / 4096 / 8192 : mémoire | 2,22 / 2,45 / 2,99 Go | 1,06 / 1,12 / 1,31 Go |
| Chargement : fichier en RAM / cache disque vidé | 8,3 / 8,1 s | 3,7 / 5,5 s |
| Après un embedding, `MAX_LOADED_MODELS=1` | +4,7 s (rechargement) | +3,5 s |
| Après un embedding, `MAX_LOADED_MODELS=2` | 0 s | 0 s |
| Flash attention coupée / activée / + KV q8_0 | 58 / 51,9 / 50,6 s ; génération 9,4 / 7,7 / 6,0 tok/s | 27,1 / 23,4 / 24,5 s |
| Mémoire : flash attention coupée / activée / + KV q8_0 | 2,60 / 2,45 / 2,24 Go | 1,17 / 1,12 / 1,07 Go |

Swap : au plus 2 pages sur toute la campagne ; RAM disponible jamais sous 3,8 Go.
Après la campagne : `memo-ollama-warmup` charge `llama3.2` et `nomic-embed-text` 6 s après un redémarrage
d'Ollama ; 4,5 Go restent disponibles ; une question ne paie plus que 2 ms de chargement.

## Exigences pour le chat (tâche 21)

- Streaming obligatoire : après le premier mot, ≈ 7 tokens/s, à peu près la vitesse de lecture.
- Sources affichées dès la fin de la recherche, avant la génération (pendant les ≈ 18 s de lecture du prompt).
- Indicateur en étapes (« Recherche dans vos documents… », « Lecture de 4 extraits… ») avec le temps écoulé.
- Bouton « Arrêter » ; envoi désactivé pendant une réponse.
- File d'attente visible : `OLLAMA_NUM_PARALLEL=1`, une seconde question attend la fin de la première.
- `num_predict` ≈ 300 tokens.

---

# Annexe : toutes les mesures et réponses (sortie de `report.php`)

| Essai | Modèle | Extraits | Threads | Ctx | À froid (s) | 1er mot (s) | Total (s) | Prompt (tokens) | Lecture (tok/s) | Génération (tok/s) | Tokens générés | Modèle (Mo) | RAM dispo min (Mo) | Swap (pages) |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| base | llama3.2 | 5 longs | auto | auto | 72.99 (chargement 8.3) | 53.6 | 64.5 | 1451.5 | 26.9 | 6.9 | 46 |  | 3842 | 0 |
| base | llama3.2:1b | 5 longs | auto | auto | 31.63 (chargement 4.62) | 21.4 | 27.4 | 1451 | 68 | 12.1 | 76.5 | 1453 | 3864 | 0 |
| base | qwen2.5:1.5b | 5 longs | auto | auto | 31.03 (chargement 3.71) | 22.2 | 25.2 | 1443.5 | 65.7 | 16.8 | 53 | 1119 | 5438 | 2 |
| base | qwen2.5:3b | 5 longs | auto | auto | 70.62 (chargement 8.8) | 48.3 | 49.6 | 1443 | 29.8 | 8.1 | 11 | 2068 | 4826 | 1 |
| base | gemma3:1b | 5 longs | auto | auto | 28.86 (chargement 3.83) | 20 | 26.2 | 1297.5 | 65.8 | 16.5 | 44 | 842 | 4841 | 0 |
| extraits | llama3.2 | 5 courts | auto | auto | - | 21.7 | 37.2 | 650 | 29.9 | 6 | 49 | 2449 | 4519 | 2 |
| extraits | llama3.2 | 4 longs | auto | auto | - | 54 | 63.7 | 1176 | 22.5 | 4.8 | 46 | 2449 | 4073 | 1 |
| extraits | llama3.2 | 4 courts | auto | auto | - | 17.9 | 28.6 | 566 | 31.7 | 6.6 | 47 | 2449 | 3938 | 0 |
| extraits | llama3.2 | 3 longs | auto | auto | - | 36.8 | 42.7 | 960 | 26.7 | 6.5 | 38 | 2449 | 3618 | 0 |
| extraits | llama3.2 | 3 courts | auto | auto | - | 14 | 24 | 493 | 35.5 | 7.5 | 49 | 2449 | 3469 | 0 |
| extraits | qwen2.5:3b | 5 courts | auto | auto | - | 26.2 | 27.7 | 644 | 26.1 | 7.2 | 11 | 2068 | 3477 | 0 |
| extraits | qwen2.5:3b | 4 longs | auto | auto | - | 47.1 | 49.9 | 1190 | 24.7 | 7 | 11 | 2068 | 4938 | 0 |
| extraits | qwen2.5:3b | 4 courts | auto | auto | - | 19.2 | 25.4 | 556 | 30.3 | 7.4 | 41 | 2068 | 4847 | 0 |
| extraits | qwen2.5:3b | 3 longs | auto | auto | - | 38.8 | 40.8 | 977 | 25.4 | 7.1 | 11 | 2068 | 4778 | 0 |
| extraits | qwen2.5:3b | 3 courts | auto | auto | - | 16.5 | 25.5 | 486 | 29.5 | 6.4 | 26 | 2068 | 4689 | 0 |
| extraits | qwen2.5:1.5b | 5 courts | auto | auto | - | 13.3 | 28.5 | 642 | 46.3 | 11.1 | 56 | 1119 | 4737 | 0 |
| extraits | qwen2.5:1.5b | 4 longs | auto | auto | - | 24.8 | 29.6 | 1189 | 48.5 | 12.3 | 54 | 1119 | 5930 | 0 |
| extraits | qwen2.5:1.5b | 4 courts | auto | auto | - | 9.8 | 14 | 555 | 56.7 | 12.8 | 54 | 1119 | 5855 | 0 |
| extraits | qwen2.5:1.5b | 3 longs | auto | auto | - | 18.4 | 21.2 | 978 | 50.9 | 12.4 | 54 | 1119 | 5791 | 0 |
| extraits | qwen2.5:1.5b | 3 courts | auto | auto | - | 7.5 | 8.1 | 486 | 61 | 16.8 | 11 | 1119 | 5728 | 0 |
| extraits | llama3.2:1b | 5 courts | auto | auto | - | 8.4 | 9.1 | 651 | 79.3 | 15.5 | 11 | 1453 | 5634 | 0 |
| extraits | llama3.2:1b | 4 longs | auto | auto | - | 16.6 | 22.5 | 1175 | 70.8 | 13.4 | 68 | 1453 | 5574 | 0 |
| extraits | llama3.2:1b | 4 courts | auto | auto | - | 7.4 | 12.1 | 565 | 76.6 | 12.7 | 19 | 1453 | 5500 | 0 |
| extraits | llama3.2:1b | 3 longs | auto | auto | - | 15.6 | 22 | 958 | 58.8 | 9.7 | 53 | 1453 | 5411 | 0 |
| extraits | llama3.2:1b | 3 courts | auto | auto | - | 5.8 | 8.4 | 494 | 85.9 | 14.1 | 57 | 1453 | 5361 | 0 |
| extraits | gemma3:1b | 5 courts | auto | auto | - | 13.1 | 19.6 | 598 | 49.2 | 11.3 | 57 | 842 | 5363 | 0 |
| extraits | gemma3:1b | 4 longs | auto | auto | - | 16.9 | 21.8 | 1078 | 63.9 | 13.7 | 40 | 842 | 6119 | 0 |
| extraits | gemma3:1b | 4 courts | auto | auto | - | 6.6 | 10.2 | 519 | 83.1 | 19.8 | 71 | 842 | 6050 | 0 |
| extraits | gemma3:1b | 3 longs | auto | auto | - | 11.9 | 14.7 | 889 | 75.5 | 19.1 | 40 | 842 | 5961 | 0 |
| extraits | gemma3:1b | 3 courts | auto | auto | - | 5.6 | 11.2 | 452 | 80.5 | 15.1 | 101 | 842 | 5909 | 0 |
| threads | llama3.2 | 5 longs | 2 | auto | - | 94.8 | 113.2 | 1452 | 15.4 | 4.7 | 46 | 2449 | 4316 | 0 |
| threads | llama3.2 | 5 longs | 3 | auto | - | 73.9 | 91.1 | 1451 | 19.6 | 5.9 | 56 | 2449 | 4327 | 0 |
| threads | llama3.2 | 5 longs | 4 | auto | - | 52 | 63.7 | 1452 | 28 | 7.1 | 46 | 2449 | 4355 | 0 |
| contexte | llama3.2 | 5 longs | auto | 2048 | - | 55.8 | 64.4 | 1452 | 27 | 8.4 | 46 | 2223 | 4383 | 0 |
| contexte | llama3.2 | 5 longs | auto | 8192 | - | 49.5 | 58.2 | 1452 | 29.2 | 8.2 | 46 | 2987 | 3837 | 0 |
| froid-disque | llama3.2 | 5 longs | auto | auto | - | 63.9 | 69.5 | 1452 | 26 | 8.3 | 46 | 2449 | 4711 | 0 |
| avant-embedding | llama3.2 | 5 longs | auto | auto | - | 47.9 | 53.8 | 1451 | 30.4 | 7.7 | 46 | 2449 | 4573 | 0 |
| apres-embedding | llama3.2 | 5 longs | auto | auto | - | 55.6 | 61.2 | 1451 | 28.5 | 8.2 | 46 | 2449 | 4713 | 0 |
| threads | qwen2.5:1.5b | 5 longs | 2 | auto | - | 43.9 | 52.7 | 1443 | 33 | 11.1 | 52 | 1119 | 5986 | 0 |
| threads | qwen2.5:1.5b | 5 longs | 3 | auto | - | 30.5 | 38.1 | 1442 | 47.8 | 14.4 | 54 | 1119 | 6030 | 0 |
| threads | qwen2.5:1.5b | 5 longs | 4 | auto | - | 23.4 | 29.1 | 1442 | 61.7 | 16.7 | 54 | 1119 | 6006 | 0 |
| contexte | qwen2.5:1.5b | 5 longs | auto | 2048 | - | 27.2 | 30.7 | 1445 | 57.5 | 14.9 | 52 | 1061 | 6035 | 0 |
| contexte | qwen2.5:1.5b | 5 longs | auto | 8192 | - | 30.7 | 31.5 | 1445 | 45.9 | 15.4 | 52 | 1310 | 5829 | 0 |
| froid-disque | qwen2.5:1.5b | 5 longs | auto | auto | - | 34.6 | 38.9 | 1444 | 49.8 | 12.1 | 52 | 1119 | 6063 | 0 |
| avant-embedding | qwen2.5:1.5b | 5 longs | auto | auto | - | 24.4 | 27.6 | 1444 | 59.4 | 16.9 | 54 | 1119 | 6074 | 0 |
| apres-embedding | qwen2.5:1.5b | 5 longs | auto | auto | - | 31.6 | 36 | 1445 | 51.4 | 12.4 | 54 | 1119 | 6081 | 0 |
| fa-off | llama3.2 | 5 longs | auto | auto | 98.98 (chargement 8.41) | 58 | 63.4 | 1452 | 25.2 | 9.2 | 46 | 2601 | 4414 | 0 |
| fa-off | qwen2.5:1.5b | 5 longs | auto | auto | 33.51 (chargement 2.97) | 27.1 | 35.9 | 1444 | 53.1 | 16 | 54 | 1167 | 4426 | 0 |
| fa-on | llama3.2 | 5 longs | auto | auto | 69.58 (chargement 4.26) | 51.9 | 58.7 | 1453 | 27.9 | 7.2 | 46 | 2449 | 4430 | 0 |
| fa-on | qwen2.5:1.5b | 5 longs | auto | auto | 32.72 (chargement 2.93) | 23.4 | 27.8 | 1444 | 61.5 | 17 | 54 | 1119 | 4453 | 0 |
| kv-q8 | llama3.2 | 5 longs | auto | auto | 84.96 (chargement 3.94) | 50.6 | 60.2 | 1452 | 28.7 | 5.8 | 56 | 2241 | 4774 | 0 |
| kv-q8 | qwen2.5:1.5b | 5 longs | auto | auto | 30.83 (chargement 2.97) | 24.5 | 29.6 | 1443 | 58.9 | 15.7 | 54 | 1068 | 4794 | 0 |
| deux-modeles | llama3.2 | 5 longs | auto | auto | - | 63.3 | 71 | 1452 | 24.4 | 7.2 | 56 | 2449 | 4450 | 0 |
| deux-modeles-apres-embedding | llama3.2 | 5 longs | auto | auto | - | 49.5 | 57.9 | 1435 | 29.1 | 7.8 | 66 | 2449 | 4296 | 0 |
| deux-modeles | qwen2.5:1.5b | 5 longs | auto | auto | - | 29.6 | 32.9 | 1444 | 56.4 | 16 | 52 | 1119 | 5801 | 0 |
| deux-modeles-apres-embedding | qwen2.5:1.5b | 5 longs | auto | auto | - | 23.6 | 45.1 | 1456 | 61.8 | 11.7 | 250 | 1119 | 5749 | 0 |

Médianes, hors réponse à froid pour le premier mot, le total et la lecture du prompt.

## Réponses

### base | llama3.2 | 5 long | threads auto | ctx auto

**simple n°1** (72.99 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**simple n°2** (64.46 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (68.04 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier. Puisque le montant du devis D-2026-114 est de 4 860 € HT, qui est supérieur à 1 500 € HT, il faut que le montant soit validé par le gérant.

**multi n°2** (66.57 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier. Puisque le montant du devis D-2026-114 est de 4 860 € HT, qui est supérieur à 1 500 € HT, il faut que le montant soit validé par la directrice financière, Mme Claire Odet.

**absente n°1** (48.85 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°2** (50.46 s) :

> Je ne trouve pas cette information dans vos documents.

### base | llama3.2:1b | 5 long | threads auto | ctx auto

**simple n°1** (31.63 s) :

> Selon les extraits fournis, le préavis pour résilier le contrat de maintenance informatique est de trois mois. Il est prévu que chaque partie peut résilier le contrat par lettre recommandée avec accusé de réception, en respectant un préavis de trois mois avant la date d'échéance.

**simple n°2** (25.8 s) :

> Selon les extraits fournis, le préavis pour résilier le contrat de maintenance informatique est de trois mois avant la date d'échéance. Cela signifie que si le contrat a une durée d'un an, le préavis pour résilier le contrat est de 3 mois avant le 1er mars 2026, soit le 1er février 2026.

**multi n°1** (35.45 s) :

> Non, vous ne pouvez pas accepter le devis D-2026-114 sans validation. Selon les articles 2 et 3 de la procédure d'achat, tout achat doit être validé avant la commande, et les achats urgents liés à la sécurité peuvent être engagés par le gérant seul, puis régularisés dans la semaine. En outre, les achats commandés sans validation peuvent être refusés au paiement.

**multi n°2** (31.6 s) :

> Non, il n'est pas possible d'accepter le devis D-2026-114 sans validation. Selon les informations fournies, la validation est requise pour toute commande, y compris pour accepter le devis. Cela est mentionné dans la procédure d'achat, qui précise que "toute commande validée donne lieu à un bon de commande numéroté, envoyé au fournisseur par le service comptable".

**absente n°1** (27.36 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°2** (22.3 s) :

> Je ne trouve pas cette information dans vos documents.

### base | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**simple n°1** (31.03 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant un délai de trois mois avant la date d'échéance du contrat.

**simple n°2** (25.2 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance.

**multi n°1** (31.73 s) :

> Non, nous ne pouvons pas accepter le devis D-2026-114 sans validation. Selon les procédures de l'entreprise, tout achat doit être validé selon son montant hors taxes : jusqu'à 1 500 € HT par le chef d'atelier ; de 1 500 € à 3 000 € HT par le gérant ; au-delà de 3 000 € HT par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.

**multi n°2** (33.55 s) :

> [1] Non, le devis D-2026-114 doit être validé avant la commande. [2] Les achats doivent être validés selon les montants suivants : 1 500 € HT, 3 000 € HT, et au-delà de 3 000 € HT. [3] La livraison se fait dans un délai de trois semaines après réception de l'acompte. [4] Les bons de commande, devis et factures sont archivés pendant dix ans dans le dossier comptable partagé. [5] La redevance de maintenance informatique avec Infogérance du Maine est de 690 € HT par mois, facturée au début de chaque mois et payable à 30 jours.

**absente n°1** (21.69 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°2** (22.86 s) :

> Je ne trouve pas cette information dans vos documents.

### base | qwen2.5:3b | 5 long | threads auto | ctx auto

**simple n°1** (70.62 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois, il faut envoyer la résiliation par lettre recommandée avec accusé de réception.

**simple n°2** (53.88 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois, par lettre recommandée avec accusé de réception.

**multi n°1** (49.59 s) :

> Je ne trouve pas cette information dans vos documents.

**multi n°2** (50.33 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°1** (47.4 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°2** (49.36 s) :

> Je ne trouve pas cette information dans vos documents.

### base | gemma3:1b | 5 long | threads auto | ctx auto

**simple n°1** (28.86 s) :

> Le contrat de maintenance informatique prévoit un préavis de trois mois avant la date d’échéance. La résiliation doit être envoyée par courrier recommandé avec accusé de réception.

**simple n°2** (21.69 s) :

> Le contrat de maintenance informatique prévoit un préavis de trois mois avant la date d’échéance. La résiliation doit être envoyée par courrier recommandé avec accusé de réception, en respectant un préavis de trois mois.

**multi n°1** (28.79 s) :

> Oui, vous pouvez accepter le devis D-2026-114 sans autre validation.
> 
> Le devis est validé par M. Julien Ferrand, technico-commercial de Bois & Outils Pro, joignable du lundi au vendredi. Il doit être retourné daté, signé et revêtu de la mention « bon pour accord » pour valoir commande.

**multi n°2** (28.29 s) :

> Oui, vous pouvez accepter le devis D-2026-114 sans autre validation. Le devis est validé avant la commande, par le chef d’atelier, et doit être retourné daté, signé et revêtu de la mention « bon pour accord » pour valoir commande. Le client doit fournir un bon de commande numéroté, envoyé au service comptable pour qu’il prépare la réception du matériel.

**absente n°1** (20.36 s) :

> La prime de fin d’année est versée par virement dans les 10 jours ouvrés qui suivent la validation de la note.

**absente n°2** (26.2 s) :

> Le montant de la prime de fin d’année versée aux salariés est de 150 € par salarié.

### extraits | llama3.2 | 5 short | threads auto | ctx auto

**simple n°1** (47.01 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. Pour envoyer la résiliation, il faut le faire par lettre recommandée avec accusé de réception.

**multi n°1** (37.23 s) :

> Selon l'extrait [2], tout achat est validé avant la commande selon son montant hors taxes. Pour le devis D-2026-114, le montant est de 4 860 € HT, qui dépasse le seuil de 1 500 € HT. Par conséquent, le devis doit être validé par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.

**absente n°1** (23.04 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | llama3.2 | 4 long | threads auto | ctx auto

**simple n°1** (63.73 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (74.87 s) :

> Selon [2], un achat est validé avant la commande selon son montant hors taxes. Pour le montant de 4 860 € HT, le montant à prendre en compte est celui de la commande entière, il est interdit de la découper en plusieurs petites commandes pour rester sous un seuil. 
> 
> Par conséquent, le devis D-2026-114 doit être validé par la directrice financière, Mme Claire Odet, qui doit émettre une validation écrite et au moins deux devis comparatifs.

**absente n°1** (62.71 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | llama3.2 | 4 short | threads auto | ctx auto

**simple n°1** (28.6 s) :

> Selon les extraits fournis, le préavis pour résilier le contrat de maintenance informatique est de trois mois, et la résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (32.66 s) :

> Selon la procédure d'achat [2], un achat est validé avant la commande selon son montant hors taxes. Pour le devis D-2026-114, le montant est de 4 860 € HT, qui dépasse le seuil de 3 000 € HT. Par conséquent, le devis doit être validé par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.

**absente n°1** (16.97 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | llama3.2 | 3 long | threads auto | ctx auto

**simple n°1** (42.67 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (60.8 s) :

> Selon les extraits [2] et [3], un achat de moins de 1 500 € HT est validé par le chef d'atelier, tandis qu'un achat de 1 500 € à 3 000 € HT est validé par le gérant. Puisque le montant du devis D-2026-114 est de 4 860 € HT, il doit être validé par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.

**absente n°1** (35.49 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | llama3.2 | 3 short | threads auto | ctx auto

**simple n°1** (23.98 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. Pour envoyer la résiliation, il faut le faire par lettre recommandée avec accusé de réception.

**multi n°1** (31.73 s) :

> Selon les extraits fournis, le devis D-2026-114 peut être accepté sans autre validation si son montant hors taxes est inférieur à 1 500 € HT. Cependant, si le montant est supérieur à 1 500 € HT, la validation est requise selon les seuils de validation mentionnés dans l'extrait [2]. Dans ce cas, le montant total de la commande est de 4 860 € HT, qui dépasse le seuil de 1 500 € HT. Par conséquent, le devis doit être validé par la directrice financière, Mme Claire Odet, avec au moins deux devis comparatifs.

**absente n°1** (12 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:3b | 5 short | threads auto | ctx auto

**simple n°1** (40.56 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois, et il faut envoyer la résiliation par lettre recommandée avec accusé de réception.

**multi n°1** (27.72 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°1** (23.16 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:3b | 4 long | threads auto | ctx auto

**simple n°1** (50.65 s) :

> Le préavis pour résilier le contrat est de trois mois, il faut envoyer la résiliation par lettre recommandée avec accusé de réception.

**multi n°1** (49.75 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°1** (49.92 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:3b | 4 short | threads auto | ctx auto

**simple n°1** (26.08 s) :

> Le préavis pour résilier le contrat est de trois mois, comme stipulé dans le contrat. Il faut envoyer la résiliation par lettre recommandée avec accusé de réception.

**multi n°1** (25.4 s) :

> Le devis D-2026-114 est valable sans autre validation, mais il est demandé un acompte de 30%. Le gérant doit le valider, en accordant son accord écrite.

**absente n°1** (17.52 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:3b | 3 long | threads auto | ctx auto

**simple n°1** (43.45 s) :

> Le préavis pour résilier le contrat est de trois mois, il faut envoyer la résiliation par lettre recommandée avec accusé de réception.

**multi n°1** (40.81 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°1** (35.1 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:3b | 3 short | threads auto | ctx auto

**simple n°1** (26.38 s) :

> Le préavis pour résilier le contrat est de trois mois, par lettre recommandée avec accusé de réception.

**multi n°1** (25.5 s) :

> Le devis D-2026-114 doit être validé par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs selon les seuils de validation.

**absente n°1** (13.11 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:1.5b | 5 short | threads auto | ctx auto

**simple n°1** (28.52 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception, respectant le préavis de trois mois avant la date d'échéance du contrat.

**multi n°1** (34.4 s) :

> [2] : Non, nous ne pouvons pas accepter le devis D-2026-114 sans autre validation. Selon la procédure d'achat, un achat est validé avant la commande selon son montant hors taxes : jusqu'à 1 500 € HT, par le chef d'atelier ; de 1 500 € à 3 000 € HT, par le gérant ; au-delà de 3 000 € HT, par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.
> 
> [5] : La redevance de maintenance informatique avec Infogérance du Maine doit être révisée une fois par an, à la date anniversaire du contrat, selon l'évolution de l'indice Syntec ; la hausse est plafonnée à 3 % par an.

**absente n°1** (14.32 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:1.5b | 4 long | threads auto | ctx auto

**simple n°1** (29.55 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance du contrat.

**multi n°1** (43.72 s) :

> [1] Non, le devis D-2026-114 doit être validé avant de valider la commande. [2] Le devis doit être validé par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs. [3] Le devis doit être validé par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs. [4] Non, le devis D-2026-114 doit être validé avant de valider la commande. [5] Le devis doit être validé par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.

**absente n°1** (22.19 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:1.5b | 4 short | threads auto | ctx auto

**simple n°1** (14.03 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance du contrat.

**multi n°1** (24.53 s) :

> [2] Tout achat est validé avant la commande selon son montant hors taxes : jusqu'à 1 500 € HT, par le chef d'atelier ; de 1 500 € à 3 000 € HT, par le gérant ; au-delà de 3 000 € HT, par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.
> 
> [4] Chaque achat validé donne lieu à un bon de commande numéroté, envoyé au fournisseur par le service comptable. La facture n'est payée que si elle correspond au bon de commande et au bon de livraison signé.

**absente n°1** (8.86 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:1.5b | 3 long | threads auto | ctx auto

**simple n°1** (21.24 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance du contrat.

**multi n°1** (27.49 s) :

> [2] Non, le devis D-2026-114 ne peut pas être accepté sans validation. Tout achat doit être validé selon les seuils de montant, et le paiement se fait par virement. Les validations se font dans l'outil de gestion des achats, et un achat commandé sans validation requise peut être refusé au paiement.

**absente n°1** (19.1 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | qwen2.5:1.5b | 3 short | threads auto | ctx auto

**simple n°1** (10.99 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois avant la date d'échéance. La résiliation doit être envoyée par lettre recommandée avec accusé de réception.

**multi n°1** (8.12 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°1** (7.94 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | llama3.2:1b | 5 short | threads auto | ctx auto

**simple n°1** (21.53 s) :

> [1] Le préavis pour résilier le contrat de maintenance informatique est de trois mois avant la date d'échéance. [2] Le préavis est de trois mois. [3] Le préavis est de trois mois. [4] Le préavis est de trois mois. [5] Le préavis est de trois mois.

**multi n°1** (9.13 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°1** (8.15 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | llama3.2:1b | 4 long | threads auto | ctx auto

**simple n°1** (24.84 s) :

> Selon les extraits fournis, le préavis pour résilier le contrat de maintenance informatique est de trois mois. Il est prévu que chaque partie peut résilier le contrat par lettre recommandée avec accusé de réception, en respectant un préavis de trois mois avant la date d'échéance.

**multi n°1** (22.45 s) :

> Non, il n'est pas possible d'accepter le devis D-2026-114 sans validation. Selon les informations fournies, il est nécessaire de valider l'achat avant de pouvoir accepter le devis. Cela se fait par un processus de validation écrite et au moins deux devis comparatifs, qui doivent être envoyés au fournisseur.

**absente n°1** (15.74 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | llama3.2:1b | 4 short | threads auto | ctx auto

**simple n°1** (12.14 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. Pour résilier le contrat, il faut envoyer une lettre recommandée avec accusé de réception, en respectant un préavis de trois mois avant la date d'échéance.

**multi n°1** (13.09 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°1** (6.78 s) :

> [1] La prime de fin d'année est de 1 000 €.

### extraits | llama3.2:1b | 3 long | threads auto | ctx auto

**simple n°1** (22 s) :

> Selon les extraits fournis, le préavis pour résilier le contrat de maintenance informatique est de trois mois. Il faut donc envoyer la résiliation par lettre recommandée avec accusé de réception, en respectant ce délai.

**multi n°1** (26.66 s) :

> Non, il n'est pas possible d'accepter le devis D-2026-114 sans validation. Selon les informations fournies, la validation est requise pour toute commande supérieure à 3 000 € HT, et le montant à prendre en compte est celui de la commande entière. Cela signifie que si vous commandez moins de 3 000 € HT, vous ne pouvez pas accepter le devis sans validation.

**absente n°1** (16.72 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | llama3.2:1b | 3 short | threads auto | ctx auto

**simple n°1** (11.34 s) :

> Selon les extraits, le préavis pour résilier le contrat de maintenance informatique est de trois mois avant la date d'échéance. Cela signifie que si le contrat est résilié avant le 1er mars 2026, le préavis est de 30 jours.

**multi n°1** (6.55 s) :

> Je ne trouve pas cette information dans vos documents.

**absente n°1** (8.39 s) :

> Selon les extraits, la prime de fin d'année versée aux salariés est de 2,50 € par jour de télétravail, et elle peut atteindre jusqu'à 2 jours par semaine pour les salariés des services administratifs.

### extraits | gemma3:1b | 5 short | threads auto | ctx auto

**simple n°1** (23.48 s) :

> Le préavis pour résilier le contrat est de trois mois avant la date d’échéance. La résiliation doit être envoyée par lettre recommandée avec accusé de réception.
> 
> [2]

**multi n°1** (19.6 s) :

> Oui, vous pouvez accepter le devis D-2026-114 sans autre validation. Le chef d’atelier et le gérant doivent valider le devis. Le solde à la livraison doit être payé par le chef d’atelier.

**absente n°1** (19.49 s) :

> La prime de fin d’année est versée par virement dans les 10 jours ouvrés qui suivent la validation de la note de frais. Le montant est de 2,50 € par jour de télétravail. Les congés de plus de cinq jours ouvrés doivent être demandés au moins un mois à l’avance. Les nuits d’hôtel sont remboursées sur justificatif, petit-déjeuner compris, dans la limite de 95 € par nuit en province et de 130 € par nuit à Paris et à Lyon.

### extraits | gemma3:1b | 4 long | threads auto | ctx auto

**simple n°1** (21.8 s) :

> Le préavis pour résilier le contrat est de trois mois avant la date d’échéance. La résiliation doit être envoyée par courrier recommandé avec accusé de réception.

**multi n°1** (24.27 s) :

> Oui, vous pouvez accepter le devis D-2026-114 sans autre validation.
> 
> Le devis est validé par M. Julien Ferrand, technico-commercial de Bois & Outils Pro, joignable du lundi au vendredi. Il doit être retourné daté, signé et revêtu de la mention « bon pour accord » pour valoir commande.
> 
> Il faut fournir une copie du bon de commande, du bon de livraison, et une signature.

**absente n°1** (16.27 s) :

> La prime de fin d’année est versée par virement dans les 10 jours ouvrés qui suivent la validation de la note. [4]

### extraits | gemma3:1b | 4 short | threads auto | ctx auto

**simple n°1** (15.38 s) :

> Le préavis pour résilier le contrat est de trois mois avant la date d’échéance. La résiliation peut être faite par lettre recommandée avec accusé de réception, en respectant un préavis de trois mois. La redevance de maintenance est révisée une fois par an, selon l’évolution de l’indice Syntec.  Le prestataire intervient dans un délai de 4 heures ouvrées après l’appel pour une panne bloquante, et le délai est de 2 jours ouvrés pour les autres incidents.

**multi n°1** (10.19 s) :

> Oui, vous pouvez accepter le devis D-2026-114 sans autre validation. Le chef d’atelier et le gérant doivent valider le devis, avec une validation écrite et au moins deux devis comparatifs. Mme Claire Odet, la directrice financière, doit également valider le devis.

**absente n°1** (5.84 s) :

> Je ne trouve pas cette information dans vos documents.

### extraits | gemma3:1b | 3 long | threads auto | ctx auto

**simple n°1** (13.86 s) :

> Le préavis pour résilier le contrat est de trois mois avant la date d’échéance. La résiliation doit être envoyée par courrier recommandé avec accusé de réception.

**multi n°1** (16.5 s) :

> Oui, il est possible de pouvoir accepter le devis D-2026-114 sans autre validation. Le devis est établi par M. Julien Ferrand, technico-commercial de Bois & Outils Pro, joignable du lundi au vendredi. Il doit être retourné daté, signé et revêtu de la mention « bon pour accord » pour valoir commande.
> 
> Le client doit fournir la validation du devis.

**absente n°1** (14.73 s) :

> La prime de fin d’année est versée par virement dans les 10 jours ouvrés qui suivent la validation de la note.

### extraits | gemma3:1b | 3 short | threads auto | ctx auto

**simple n°1** (11.23 s) :

> Le préavis pour résilier le contrat est de trois mois avant la date d’échéance. La résiliation doit être envoyée par lettre recommandée avec accusé de réception. La redevance de maintenance est de 690 € HT par mois, facturée au début de chaque mois, et elle est révisée une fois par an, selon l’évolution de l’indice Syntec. La redevance est plafonnée à 3 % par an.

**multi n°1** (10.59 s) :

> Oui, vous pouvez accepter le devis sans autre validation. Le solde à la livraison doit être payé avant la livraison. Le matériel est garanti deux ans, pièces et main-d’œuvre. La validation est nécessaire par le chef d’atelier, le gérant ou la directrice financière, avec une validation écrite.

**absente n°1** (12.15 s) :

> La prime de fin d’année est versée en virement dans les 10 jours ouvrés qui suivent la validation de la note de frais. Le remboursement est versé par virement dans les 10 jours ouvrés qui suivent la validation. La note de frais est déposée dans l’outil de gestion avant le 5 du mois qui suit la dépense. Les salariés des services administratifs peuvent télétravailler jusqu’à deux jours par semaine, avec une indemnité de 2,50 € par jour de télétravail.

### threads | llama3.2 | 5 long | threads 2 | ctx auto

**simple n°1** (136.19 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (113.23 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier. Puisque le montant du devis D-2026-114 est de 4 860 € HT, qui est supérieur à 1 500 € HT, il faut que le montant soit validé par la directrice financière, Mme Claire Odet.

**absente n°1** (96.96 s) :

> Je ne trouve pas cette information dans vos documents.

### threads | llama3.2 | 5 long | threads 3 | ctx auto

**simple n°1** (92.74 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois avant la date d'échéance. Pour envoyer la résiliation, il faut le faire par lettre recommandée avec accusé de réception.

**multi n°1** (91.05 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier, tandis qu'un achat de 1 500 € à 3 000 € HT est validé par le gérant. Puisque le montant du devis D-2026-114 est de 4 860 € HT, il doit être validé par la directrice financière, Mme Claire Odet.

**absente n°1** (73.19 s) :

> Je ne trouve pas cette information dans vos documents.

### threads | llama3.2 | 5 long | threads 4 | ctx auto

**simple n°1** (70.53 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (63.65 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier. Puisque le montant du devis D-2026-114 est de 4 860 € HT, qui est supérieur à 1 500 € HT, il faut obtenir la validation écrite et au moins deux devis comparatifs de la directrice financière, Mme Claire Odet.

**absente n°1** (53.49 s) :

> Je ne trouve pas cette information dans vos documents.

### contexte | llama3.2 | 5 long | threads auto | ctx 2048

**simple n°1** (64.4 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (78.03 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier, tandis qu'un achat de 1 500 € à 3 000 € HT est validé par le gérant. Puisque le devis D-2026-114 correspond à un achat de 4 860 € HT, il doit être validé par la directrice financière, Mme Claire Odet.

**absente n°1** (54.93 s) :

> Je ne trouve pas cette information dans vos documents.

### contexte | llama3.2 | 5 long | threads auto | ctx 8192

**simple n°1** (62.13 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (58.22 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier. Puisque le montant du devis D-2026-114 est de 4 860 € HT, il doit être validé par le gérant.

**absente n°1** (49.58 s) :

> Je ne trouve pas cette information dans vos documents.

### froid-disque | llama3.2 | 5 long | threads auto | ctx auto

**simple n°1** (69.49 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

### avant-embedding | llama3.2 | 5 long | threads auto | ctx auto

**simple n°1** (53.82 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

### apres-embedding | llama3.2 | 5 long | threads auto | ctx auto

**simple n°1** (61.22 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

### threads | qwen2.5:1.5b | 5 long | threads 2 | ctx auto

**simple n°1** (52.68 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance.

**multi n°1** (56.9 s) :

> [2] Non, nous ne pouvons pas accepter le devis D-2026-114 sans validation. Tout achat est validé selon le montant hors taxes, avec des seuils différents pour chaque niveau de validation. Le devis doit être signé et revêtu de la mention « bon pour accord » pour valoir commande.

**absente n°1** (43.71 s) :

> Je ne trouve pas cette information dans vos documents.

### threads | qwen2.5:1.5b | 5 long | threads 3 | ctx auto

**simple n°1** (38.12 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance du contrat.

**multi n°1** (38.99 s) :

> [1] Non, le devis D-2026-114 doit être validé avant la commande. [2] Les achats doivent être validés selon les montants et les seuils spécifiés. [3] La livraison est offerte pour toute commande supérieure à 3 000 € HT. [4] Les bons de commande sont numérotés et envoyés au fournisseur. [5] La redevance de maintenance informatique est de 690 € HT par mois, révisée une fois par an.

**absente n°1** (28.66 s) :

> Je ne trouve pas cette information dans vos documents.

### threads | qwen2.5:1.5b | 5 long | threads 4 | ctx auto

**simple n°1** (31.49 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant un délai de trois mois avant la date d'échéance du contrat.

**multi n°1** (29.11 s) :

> [2] Non, nous ne pouvons pas accepter le devis D-2026-114 sans validation. Tout achat est validé selon le montant hors taxes, et les seuils de validation sont définis pour chaque catégorie de commande. Le montant à prendre en compte est celui de la commande entière, et il est interdit de la découper en plusieurs petites commandes pour rester sous un seuil.

**absente n°1** (23.54 s) :

> Je ne trouve pas cette information dans vos documents.

### contexte | qwen2.5:1.5b | 5 long | threads auto | ctx 2048

**simple n°1** (30.74 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance.

**multi n°1** (45.67 s) :

> [1] Non, le devis D-2026-114 doit être validé avant la commande. [2] Les achats doivent respecter les seuils de validation : jusqu'à 1 500 € HT par le chef d'atelier ; de 1 500 € à 3 000 € HT par le gérant ; au-delà de 3 000 € HT par la directrice financière, avec une validation écrite et au moins deux devis comparatifs. [3] La livraison et la garantie sont offerts pour toute commande supérieure à 3 000 € HT. [4] Chaque achat validé donne lieu à un bon de commande numéroté, envoyé au fournisseur par le service comptable. [5] La redevance de maintenance informatique est de 690 € HT par mois, facturée au début de chaque mois et payable à 30 jours, révisée une fois par an selon l'évolution de l'indice Syntec.

**absente n°1** (28.63 s) :

> Je ne trouve pas cette information dans vos documents.

### contexte | qwen2.5:1.5b | 5 long | threads auto | ctx 8192

**simple n°1** (38 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance.

**multi n°1** (30.34 s) :

> [2] Non, nous ne pouvons pas accepter le devis D-2026-114 sans validation. Tout achat est validé selon son montant hors taxes, selon les seuils de validation mentionnés dans la procédure d'achat. Les achats sous les seuils peuvent être validés par le chef d'atelier, le gérant, ou la directrice financière, en fonction du montant. Les achats supérieurs à 3 000 € HT nécessitent la validation écrite et au moins deux devis comparatifs.

**absente n°1** (31.45 s) :

> Je ne trouve pas cette information dans vos documents.

### froid-disque | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**simple n°1** (38.85 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance.

### avant-embedding | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**simple n°1** (27.62 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance du contrat.

### apres-embedding | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**simple n°1** (35.97 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant un délai de trois mois avant la date d'échéance du contrat.

### fa-off | llama3.2 | 5 long | threads auto | ctx auto

**simple n°1** (98.98 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (72.56 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier. Puisque le montant du devis D-2026-114 est de 4 860 € HT, qui est supérieur à 1 500 € HT, il faut que le montant soit validé par la directrice financière, Mme Claire Odet.

**absente n°1** (54.32 s) :

> Je ne trouve pas cette information dans vos documents.

### fa-off | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**simple n°1** (33.51 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance du contrat.

**multi n°1** (43.72 s) :

> [1] Non, le devis D-2026-114 doit être validé avant la commande. [2] Les achats doivent être validés selon les montants suivants : 1 500 € HT, 1 500 € à 3 000 € HT, et au-delà de 3 000 € HT. [3] La livraison est offerte pour toute commande supérieure à 3 000 € HT. [4] Les bons de commande, devis et factures doivent être archivés pendant dix ans dans le dossier comptable partagé. [5] La redevance de maintenance informatique avec Infogérance du Maine est de 690 € HT par mois, facturée au début de chaque mois et payable à 30 jours. [6] Les interventions hors de ce périmètre (installation d’un nouveau logiciel, déménagement du matériel) font l’objet d’un devis séparé, au tarif de 75 € HT de l’heure. [7] Les factures sont envoyées par email au service comptable de la menuiserie.

**absente n°1** (28.02 s) :

> Je ne trouve pas cette information dans vos documents.

### fa-on | llama3.2 | 5 long | threads auto | ctx auto

**simple n°1** (69.58 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être effectuée par lettre recommandée avec accusé de réception.

**multi n°1** (63.95 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier. Puisque le montant du devis D-2026-114 est de 4 860 € HT, qui est supérieur à 1 500 € HT, il faut que le montant soit validé par la directrice financière, Mme Claire Odet.

**absente n°1** (53.49 s) :

> Je ne trouve pas cette information dans vos documents.

### fa-on | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**simple n°1** (32.72 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance du contrat.

**multi n°1** (33.12 s) :

> Non, nous ne pouvons pas accepter le devis D-2026-114 sans validation. Selon les procédures de l'entreprise, tout achat doit être validé selon le montant hors taxes : jusqu'à 1 500 € HT par le chef d'atelier ; de 1 500 € à 3 000 € HT par le gérant ; et au-delà de 3 000 € HT par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.

**absente n°1** (22.53 s) :

> Je ne trouve pas cette information dans vos documents.

### kv-q8 | llama3.2 | 5 long | threads auto | ctx auto

**simple n°1** (84.96 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois avant la date d'échéance. Pour envoyer la résiliation, il faut le faire par lettre recommandée avec accusé de réception.

**multi n°1** (69.34 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier, tandis qu'un achat de 1 500 € à 3 000 € HT est validé par le gérant. Puisque le devis D-2026-114 correspond à un achat de 4 860 € HT, il doit être validé par la directrice financière, Mme Claire Odet.

**absente n°1** (51.07 s) :

> Je ne trouve pas cette information dans vos documents.

### kv-q8 | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**simple n°1** (30.83 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance du contrat.

**multi n°1** (35.71 s) :

> Non, nous ne pouvons pas accepter le devis D-2026-114 sans validation. Selon les procédures de l'entreprise, tout achat doit être validé selon le montant hors taxes : jusqu'à 1 500 € HT par le chef d'atelier ; de 1 500 € à 3 000 € HT par le gérant ; au-delà de 3 000 € HT par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.

**absente n°1** (23.58 s) :

> Je ne trouve pas cette information dans vos documents.

### deux-modeles | llama3.2 | 5 long | threads auto | ctx auto

**simple n°1** (70.99 s) :

> Selon l'extrait [1], le préavis pour résilier le contrat de maintenance informatique est de trois mois avant la date d'échéance. Pour envoyer la résiliation, il faut le faire par lettre recommandée avec accusé de réception.

### deux-modeles-apres-embedding | llama3.2 | 5 long | threads auto | ctx auto

**multi n°1** (57.91 s) :

> Selon l'extrait [2], un achat de moins de 1 500 € HT est validé par le chef d'atelier. Puisque le montant du devis D-2026-114 est de 4 860 € HT, il doit être validé par le gérant.

### deux-modeles | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**simple n°1** (32.87 s) :

> Le préavis pour résilier le contrat de maintenance informatique est de trois mois. La résiliation doit être envoyée par lettre recommandée avec accusé de réception, respectant le délai de trois mois avant la date d'échéance.

### deux-modeles-apres-embedding | qwen2.5:1.5b | 5 long | threads auto | ctx auto

**multi n°1** (45.06 s) :

> [1] Non, le devis D-2026-114 doit être validé avant la commande. [2] Tout achat est validé selon le montant hors taxes : jusqu'à 1 500 € HT par le chef d'atelier ; de 1 500 € à 3 000 € HT par le gérant ; au-delà de 3 000 € HT par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs. [3] La livraison se fait dans un délai de trois semaines après réception de l'acompte, et la garantie est de deux ans, pièces et main-d'œuvre. [4] Chaque achat validé donne lieu à un bon de commande numéroté, envoyé au fournisseur par le service comptable. [5] La redevance de maintenance est de 690 € HT par mois, facturée au début de chaque mois et payable à 30 jours, révisée une fois par an selon l'évolution de l'indice Syntec.
