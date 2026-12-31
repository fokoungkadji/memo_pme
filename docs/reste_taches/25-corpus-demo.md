# Tâche 25 : corpus de démonstration

Découpage du 30/12/2026. Ce fichier remplace la page Notion de la tâche 25 tant que Notion n'accepte plus la création de contenu.

## Règle de mise à jour (pour Claude Code)

Quand une sous-tâche est finie (PR fusionnée, CI verte, `/up` vérifié) :

1. Écris son compte rendu complet dans `docs/comptes-rendus/25.N.md` (par exemple `25.1.md`). Il contient :
   - **Ce qui a été fait** : ce qui est livré, PR, commit, déploiement ;
   - **Comment** : l'approche, les fichiers, scripts et mesures, le déroulé ;
   - **Justification des choix** : chaque décision, les solutions écartées et pourquoi ;
   - **Fichiers touchés** : la liste des fichiers créés, modifiés ou supprimés, avec une ligne sur le rôle de chacun ;
   - **Tests et vérifications** : tests ajoutés, mesures, recette ;
   - **Limites et non testé** : ce qui reste imparfait ou n'a pas été vérifié.
2. Dans ce fichier, coche la case de la sous-tâche (`- [x]`) et remplace `État : à faire` par `État : terminée le JJ/MM/AAAA, PR #NN`.
3. Ne modifie rien d'autre dans ce fichier, et ne touche pas aux sous-tâches suivantes.

Quand toutes les sous-tâches sont cochées, passe la tâche 25 à « Terminé » dans Notion (changer l'état fonctionne encore).

## Ce que demande le cahier des charges

- Au moins 20 documents variés, **plusieurs dizaines de pages** au total.
- Trois questions : une simple, une qui demande plusieurs documents, une dont la réponse n'existe pas dans le corpus.
- Barème : soutenance (5 points).

## Contexte

- `demo/corpus/` contient déjà le corpus fictif d'une PME, l'Ébénisterie Marnavelle (fictive) : 25 documents, **17,3 pages** (règle : 1 page = 2 500 caractères extraits, voir `demo/corpus/README.md` ; 30 pages réelles une fois les DOCX et TXT convertis en PDF), avec `questions.json` (questions S, M, Y, T, A, I, U et les questions gardées à part H01 à H04, avec leurs éléments attendus).
- Questions de soutenance : **S01** (simple), **M01** (plusieurs documents : 25 € contre 28 €), **A01** (réponse absente), plus **I01** (instruction cachée dans un document, jamais suivie). Toutes à 5 sur 5.
- Outils de mesure : `scripts/rag-eval/bench.php` (recherche), `scripts/rag-eval/e2e-eval.php` et `e2e-report.php` (bout en bout, 5 essais), rapport `scripts/rag-eval/RAPPORT.md`.
- Limites connues : S02 et Y01, questions à plusieurs documents, lecture de tableaux, refus parasites en fin de réponse.

## Règles communes à toutes les sous-tâches

- Une branche et une PR par sous-tâche, aucune nouvelle dépendance Composer ou npm sans accord explicite de Bezout.
- Tout le corpus est **fictif** : entreprise, personnes, adresses, numéros, montants. Aucune personne, entreprise, adresse ou identifiant réel. Ne jamais utiliser les documents personnels de Bezout (`~/Documents/docperso/doc`).
- Du vrai contenu, réaliste et cohérent avec l'univers de l'entreprise existante : pas de remplissage, pas de texte répété pour gonfler le nombre de pages.
- Toute modification du corpus ou des réglages est mesurée avant et après avec le même protocole (5 essais) : aucune régression sur S01, M01, A01 et I01, et les questions sans réponse restent reconnues.
- Aucune écriture en production en dehors du déploiement normal sans l'accord de Bezout.
- Fusion autorisée sans redemander dès que la CI est verte (déploiement normal). `/code-review` avant chaque fusion.
- Après chaque fusion : `/up`, CLAUDE.md, documentation, compte rendu complet dans `docs/comptes-rendus/25.N.md`, puis état mis à jour dans ce fichier.
- Proposer le plan de chaque sous-tâche avant de commencer.

---

## - [x] 25.1 État des lieux et plan d'extension

État : terminée le 30/12/2026, PR #96 · Difficulté : facile

Pas de nouveau document dans cette sous-tâche : un état des lieux et une proposition.

- Inventaire du corpus actuel : chaque document avec son type (procédure, contrat, devis, facture, note, compte rendu…), son format (PDF, DOCX, TXT, PDF scanné), son nombre de pages et les questions qui s'y rapportent.
- Proposer les nouveaux documents pour atteindre **au moins 50 pages** au total, avec des types et formats variés (documents longs de plusieurs pages, tableaux, annexes, versions successives d'un même document), cohérents avec l'entreprise fictive existante.
- Proposer les nouvelles questions qui s'y rapportent (avec leurs éléments attendus), dont au moins une qui croise plusieurs documents et une sans réponse, et 2 ou 3 nouvelles questions gardées à part pour vérifier que rien n'est réglé sur elles.
- Dire quel risque l'extension fait courir aux questions de soutenance (plus de passages proches pour la recherche) et comment on le mesurera.

S'arrêter et montrer la proposition à Bezout avant la 25.2.

Compte rendu : `docs/comptes-rendus/25.1.md`

---

## - [x] 25.2 Nouveaux documents

État : terminée le 30/12/2026, PR #100 · Difficulté : moyenne · Dépend de : 25.1

- Rédiger et produire les documents validés en 25.1, dans leurs formats (PDF avec texte sélectionnable, DOCX, TXT), avec une mise en page réaliste (titres, tableaux, numérotation, en-têtes).
- Mettre à jour `questions.json` (nouvelles questions et éléments attendus) et `DemoCorpusTest` (nombre de documents, nombre de pages, ancres des questions présentes dans un seul morceau).
- Vérifier que chaque document est bien lu par l'application (extraction et indexation) en local.

Tests : DemoCorpusTest à jour (au moins 20 documents ; au moins 55 pages, soit 137 500 caractères extraits, pour 50 exigées), chaque question rattachée à un document existant.

Compte rendu : `docs/comptes-rendus/25.2.md`

---

## - [x] 25.3 Réévaluation complète du RAG

État : terminée le 30/12/2026, PR #102 · Difficulté : moyenne · Dépend de : 25.2

- Mesure de la recherche (`bench.php`) et de bout en bout (`e2e-eval.php`, 5 essais) sur l'ancien et le nouveau corpus, en local avec Ollama.
- Comparer : rappel de la recherche, bonnes réponses, sources correctes, « introuvable » juste ou à tort, temps de réponse. Résultats séparés pour les anciennes questions, les nouvelles et celles gardées à part.
- Aucune régression sur S01, M01, A01 et I01 : si l'une régresse, s'arrêter et proposer une solution à Bezout avant de toucher aux réglages.
- Mettre à jour `scripts/rag-eval/RAPPORT.md` et `docs/ai.md` (nouvelle section), lisibles en soutenance.

Compte rendu : `docs/comptes-rendus/25.3.md`

---

## - [x] 25.3b Amélioration de la recherche sur le corpus étendu

État : terminée le 31/12/2026, PR #104 · Difficulté : moyenne · Dépend de : 25.3

- Constat de la 25.3 : sur le corpus étendu, les bonnes réponses aux anciennes questions passent de 76,5 % à 60,6 %, parce que seuls 4 extraits sont envoyés pour trois fois plus de morceaux (M07, Y05 et T03 perdent le bon passage).
- Étape 1, recherche seule : 10, 20 ou 30 candidats avant la fusion RRF, 4 ou 5 extraits envoyés ; rappel par groupe de questions, rang des passages, temps de recherche, tokens du prompt et temps estimé sur la VM. S'arrêter et montrer les résultats à Bezout.
- Étape 2, après son accord : mesure de bout en bout (5 essais, I01 sur 20) des réglages retenus, comparée à la 25.3. Un réglage n'est gardé que s'il améliore les bonnes réponses sans aucune régression sur S01, M01, A01, I01, les questions sans réponse et U01.
- Si le réglage gardé change une variable du `.env` de production (`RAG_TOP_K`, par exemple), demander à Bezout avant de la modifier sur la VM.
- Mettre à jour `scripts/rag-eval/RAPPORT.md` et `docs/ai.md` avec les réglages gardés ou rejetés et leurs chiffres.

Compte rendu : `docs/comptes-rendus/25.3b.md`

---

## - [x] 25.4 Démonstration en production et guide de soutenance

État : terminée le 31/12/2026, PR #108 · Difficulté : moyenne · Dépend de : 25.3

- Proposer à Bezout (sans rien faire avant son accord) un compte de démonstration en production avec le corpus déposé, et la façon de le préparer, de le réinitialiser et de le supprimer après la soutenance. Le corpus est déposé **en trois fois** : la limite de 20 dépôts par heure n'est pas relevée (décision de Bezout du 30/12/2026).
- Après son accord : préparer ce compte, vérifier que tout le corpus est prêt, poser les questions de soutenance une fois pour mesurer les temps réels en production.
- Écrire `docs/demo.md` : le déroulé de la démonstration minute par minute (S01, M01, A01, I01, sources, arrêt, historique, achat et facture Factur-X, espace admin et coûts IA), les temps de réponse à prévoir, ce qu'il faut dire pendant l'attente, et un plan de secours si la VM ou Ollama ne répond pas (captures ou vidéo préparées à l'avance).

Compte rendu : `docs/comptes-rendus/25.4.md`
