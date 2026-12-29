# Tâche 22 : suivi des tokens et des coûts IA

Découpage du 28/12/2026. Ce fichier remplace la page Notion de la tâche 22 tant que Notion n'accepte plus la création de contenu.

## Règle de mise à jour (pour Claude Code)

Quand une sous-tâche est finie (PR fusionnée, CI verte, `/up` vérifié) :

1. Écris son compte rendu complet dans `docs/comptes-rendus/22.N.md` (par exemple `22.1.md`), comme pour les tâches précédentes. Il contient :
   - **Ce qui a été fait** : ce qui est livré, PR, commit, déploiement ;
   - **Comment** : l'approche technique, les classes, tables, routes et composants créés ou modifiés, le déroulé ;
   - **Justification des choix** : chaque décision, les solutions écartées et pourquoi ;
   - **Fichiers touchés** : la liste des fichiers créés, modifiés ou supprimés, avec une ligne sur le rôle de chacun ;
   - **Tests et vérifications** : tests ajoutés, recette Chrome, mesures ;
   - **Limites et non testé** : ce qui reste imparfait ou n'a pas été vérifié.
2. Dans ce fichier, coche la case de la sous-tâche (`- [x]`) et remplace `État : à faire` par `État : terminée le JJ/MM/AAAA, PR #NN`.
3. Ne modifie rien d'autre dans ce fichier, et ne touche pas aux sous-tâches suivantes.

Quand toutes les sous-tâches sont cochées, passe la tâche 22 à « Terminé » dans Notion (changer l'état fonctionne encore).

## Ce que demande le cahier des charges

Pour chaque requête IA : l'utilisateur, la date, le modèle, les tokens lus dans la réponse de l'API et un coût estimé avec une grille tarifaire modifiable, le tout visible dans l'espace administrateur.

## Contexte

- `ai_requests` existe (tâche 20.4) : utilisateur, modèle, tokens en entrée et en sortie (vides quand Ollama ne les donne pas, par exemple après un arrêt), durée, temps avant le premier mot, statut (`AnswerOutcome`), `invalid_citations`, `message_id` (NULL après suppression d'une conversation), `estimated_cost` (vide pour l'instant).
- `GET /ai/history` expose déjà l'historique, avec `status` et `estimated_cost` à null.
- IA 100 % locale (Ollama : llama3.2 pour la génération, nomic-embed-text pour l'embedding) : il n'y a pas de facture réelle, le coût est une estimation.
- L'espace administrateur et le journal d'activité existent (tâche 19 et suivantes). Le journal ne contient jamais de titre ni de contenu.

## Règles communes à toutes les sous-tâches

- Une branche et une PR par sous-tâche, aucune nouvelle dépendance.
- Skills laravel-tdd et laravel-security ; Pint, Larastan et la suite complète au format CI doivent passer.
- Argent en nombres entiers (par exemple en micro-euros), jamais en nombres à virgule flottante.
- Aucune question ni réponse affichée dans l'espace admin : seulement des nombres et l'identité de l'utilisateur telle que l'espace admin la montre déjà ailleurs.
- Accès admin seulement, comme les autres pages admin (même code de refus).
- Aucune écriture en production en dehors du déploiement normal sans l'accord de Bezout.
- Avant chaque fusion : vérifier que le `.env` de production n'a besoin d'aucune nouvelle variable.
- Après chaque fusion : `/up`, CLAUDE.md, `docs/ai.md`, compte rendu complet dans `docs/comptes-rendus/22.N.md`, puis état mis à jour dans ce fichier.
- Proposer le plan de chaque sous-tâche avant de coder.

---

## - [x] 22.1 Grille tarifaire et calcul du coût

État : terminée le 29/12/2026, PR #64 · Difficulté : moyenne

- Table des prix : un prix par modèle, en entrée et en sortie (par exemple pour 1 million de tokens), avec une date d'effet. Modifier un prix crée une nouvelle ligne, l'ancienne reste.
- Le coût est calculé et enregistré **au moment de la requête** (dans l'enregistrement de la réponse), avec le prix en vigueur à cette date. Modifier la grille ne change jamais les coûts passés.
- Valeur par défaut défendable pour une IA locale (par exemple le prix public d'un modèle cloud de taille comparable, ou un coût tiré du temps de calcul de la VM), expliquée dans `docs/ai.md` et présentée clairement comme une estimation.
- Modèle sans prix : coût vide et signalé, jamais une erreur pour l'utilisateur.
- Réponse arrêtée ou échouée sans tokens : proposer un traitement (coût vide, ou tokens estimés à partir du texte et marqués comme estimés).
- Embeddings : dire si Ollama donne leurs tokens, quel volume ils représentent (questions et indexation), et proposer la solution la plus simple qui reste honnête.

Tests : calcul et arrondi, prix modifié sans effet sur le passé, date d'effet, modèle sans prix, réponse sans tokens, cas retenu pour les embeddings.

Compte rendu : `docs/comptes-rendus/22.1.md`

---

## - [x] 22.2 Page admin de la grille tarifaire

État : terminée le 29/12/2026, PR #67 · Difficulté : facile · Dépend de : 22.1

- Page admin listant les prix en vigueur et leur historique.
- Ajout ou modification d'un prix : validation (nombre positif, modèle connu ou libre, date d'effet), message d'erreur clair en français.
- Une ligne de journal sans donnée sensible à chaque modification.

Tests : accès refusé aux non-admins, validation, historique conservé, journal.

Recette Chrome : modifier, erreurs, clair et sombre, 1280 px et 375 px, clavier seul.

Compte rendu : `docs/comptes-rendus/22.2.md`

---

## - [x] 22.3 Page admin « Coûts IA » : liste, filtres et totaux

État : terminée le 29/12/2026, PR #69 · Difficulté : moyenne · Dépend de : 22.1

- Liste paginée des requêtes : date, utilisateur, modèle, tokens en entrée et en sortie, coût, statut.
- Filtres : période, utilisateur, modèle, statut.
- Totaux pour la période filtrée : nombre de requêtes, tokens, coût ; et regroupements par jour, par utilisateur, par modèle.
- Nombre de requêtes SQL borné (pas de requête par ligne).

Tests : filtres, totaux, regroupements, pagination, nombre de requêtes borné, accès refusé aux non-admins, aucun contenu de question ni de réponse.

Recette Chrome : filtres, totaux, clair et sombre, 1280 px et 375 px, clavier seul, console sans erreur CSP.

Compte rendu : `docs/comptes-rendus/22.3.md`

---

## - [x] 22.4 Graphique par jour et export CSV

État : terminée le 29/12/2026, PR #71 · Difficulté : moyenne · Dépend de : 22.3

- Graphique simple de l'évolution par jour (requêtes ou coût) sans nouvelle dépendance, compatible avec la CSP, lisible en clair et en sombre, avec une alternative accessible (tableau ou texte).
- Export CSV de la période filtrée, protégé contre l'injection de formules (cellules commençant par `=`, `+`, `-`, `@`, tabulation ou retour chariot), encodage lisible par un tableur français.

Tests : contenu du CSV, injection de formules neutralisée, filtres appliqués à l'export, accès refusé aux non-admins.

Recette Chrome : graphique, export ouvert dans un tableur, clair et sombre, 1280 px et 375 px.

Compte rendu : `docs/comptes-rendus/22.4.md`

---

## - [x] 22.5 API et calcul des anciennes lignes

État : terminée le 29/12/2026, PR #73 · Difficulté : facile · Dépend de : 22.1

- `GET /ai/history` renvoie le coût calculé ; `docs/api.md` et `docs/openapi.yaml` à jour.
- Commande pour calculer le coût des lignes `ai_requests` déjà en base, avec un mode « à blanc » qui affiche ce qui serait écrit sans rien écrire.
- En production : lancer d'abord le mode à blanc, montrer le résultat à Bezout, et n'écrire qu'avec son accord.

Tests : API (coût, null quand non calculable), commande à blanc sans écriture, commande réelle, lignes déjà calculées non modifiées.

Compte rendu : `docs/comptes-rendus/22.5.md`

---

## - [x] 22.6 Recette stricte de la tâche 22

État : terminée le 29/12/2026, PR #75 · Difficulté : moyenne · Dépend de : 22.1 à 22.5

- Temps 1 : recette stricte dans Chrome, sans rien corriger, liste numérotée OK/KO avec une capture par KO. S'arrêter et montrer la liste à Bezout.
- Temps 2 : corrections après son accord, avec un test quand c'est testable, puis rejeu des KO.
- À couvrir : grille, page Coûts IA, filtres, totaux, graphique, export, API, clair et sombre, 1280 px, 768 px et 375 px, clavier seul, arbre d'accessibilité de Chrome, console et réseau sans erreur.

Compte rendu : `docs/comptes-rendus/22.6.md`
