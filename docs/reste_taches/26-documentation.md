# Tâche 26 : documentation et présentation

Découpage du 31/12/2026. Ce fichier remplace la page Notion de la tâche 26 tant que Notion n'accepte plus la création de contenu.

Soutenance le **04/01/2027**. Gel : aucune fusion dans `main` à partir du **03/01/2027 à 20 h**, sauf correction urgente validée par Bezout. Toutes les sous-tâches doivent être fusionnées avant le gel.

## Règle de mise à jour (pour Claude Code)

Quand une sous-tâche est finie (PR fusionnée, CI verte, `/up` vérifié) :

1. Écris son compte rendu complet dans `docs/comptes-rendus/26.N.md` (par exemple `26.1.md`). Il contient :
   - **Ce qui a été fait** : ce qui est livré, PR, commit, déploiement ;
   - **Comment** : l'approche, les fichiers et vérifications, le déroulé ;
   - **Justification des choix** : chaque décision, les solutions écartées et pourquoi ;
   - **Fichiers touchés** : la liste des fichiers créés, modifiés ou supprimés, avec une ligne sur le rôle de chacun ;
   - **Tests et vérifications** : ce qui a été vérifié et comment ;
   - **Limites et non testé** : ce qui reste imparfait ou n'a pas été vérifié.
2. Dans ce fichier, coche la case de la sous-tâche (`- [x]`) et remplace `État : à faire` par `État : terminée le JJ/MM/AAAA, PR #NN`.
3. Ne modifie rien d'autre dans ce fichier, et ne touche pas aux sous-tâches suivantes.

Quand toutes les sous-tâches sont cochées, passe la tâche 26 à « Terminé » dans Notion (changer l'état fonctionne encore).

## Ce que demande le cahier des charges

- Documentation d'installation, guide utilisateur, code commenté.
- Présentation de l'architecture et de la partie IA et RAG.
- Barème : soutenance (5 points).

## Contexte

- La documentation existe déjà en partie : `docs/` (ai.md, security.md, deploy.md, database.md, api.md, openapi.yaml, facturation.md, legal.md, demo.md), `docs/comptes-rendus/`, `scripts/rag-eval/RAPPORT.md`, le README du corpus.
- `CLAUDE.md` n'est pas versionné : rien de la documentation livrée ne doit dépendre de lui.
- Le guide de démonstration `docs/demo.md` et les captures de soutenance existent (tâche 25.4).

## Règles communes à toutes les sous-tâches

- Une branche et une PR par sous-tâche, aucune nouvelle dépendance Composer ou npm sans accord explicite de Bezout.
- Tout ce qui est écrit est vérifié dans le code, la configuration ou une mesure existante : aucune fonctionnalité, aucun chiffre et aucune promesse inventés. Les chiffres viennent des rapports de mesure, avec leur date.
- Aucun secret, aucune donnée personnelle (adresse, email personnel, adresse IP), aucun identifiant réel de production dans la documentation ou les captures.
- Français clair, typographie française ; les garde-fous de typographie qui lisent `docs/` doivent rester verts.
- Fusion autorisée sans redemander dès que la CI est verte, **avant le gel du 03/01/2027 à 20 h**. `/code-review` avant chaque fusion.
- Après chaque fusion : `/up`, compte rendu complet dans `docs/comptes-rendus/26.N.md`, puis état mis à jour dans ce fichier.
- Proposer le plan de chaque sous-tâche avant de commencer.

---

## - [x] 26.1 Architecture et partie IA / RAG

État : terminée le 31/12/2026, PR #111 · Difficulté : moyenne

- `docs/architecture.md` : vue d'ensemble (Laravel, Livewire, MariaDB, Apache, PHP-FPM, Ollama, file de travaux, Brevo, déploiement continu), schémas en Mermaid (composants, déploiement), et le cheminement d'un document puis d'une question.
- La chaîne RAG de bout en bout, avec un schéma : extraction, découpage, embeddings, recherche hybride (vecteurs, mots-clés, synonymes, fusion RRF), consigne, génération en direct, citations, « introuvable », enregistrement, coûts.
- Les choix et leurs raisons, avec les solutions écartées et les mesures qui les justifient (IA locale, 4 extraits, règles rejetées, filtre contre les instructions cachées, place des extraits dans le message système).
- Les limites connues, assumées et mesurées.
- Un index `docs/README.md` qui présente tous les documents de `docs/` et dans quel ordre les lire.

Compte rendu : `docs/comptes-rendus/26.1.md`

---

## - [x] 26.2 Documentation d'installation

État : terminée le 31/12/2026, PR #113 · Difficulté : moyenne

- README principal du dépôt : présentation courte, prérequis avec versions, installation locale pas à pas (dont Ollama et ses modèles), lancement (serveur, worker, compilation front), tests et contrôles de qualité, comptes de démonstration locaux si un seeder existe, liens vers `docs/`.
- Installation en production : renvoi vers `docs/deploy.md`, relu et mis à jour (VM, Apache, PHP-FPM, flushpackets, Ollama et son préchauffage, file, sauvegardes, déploiement continu, retour arrière).
- Vérification réelle : suivre le README **à la lettre** dans un dossier neuf (clone propre, base neuve), noter chaque écart et corriger le README. Aucune écriture en production.

Compte rendu : `docs/comptes-rendus/26.2.md`

---

## - [x] 26.3 Guide utilisateur et guide administrateur

État : terminée le 31/12/2026, PR #116 · Difficulté : moyenne

- `docs/guide-utilisateur.md` : créer un compte, déposer des documents (formats, PDF scannés), poser des questions, lire les sources, arrêter une réponse, historique, requêtes et achats, factures, jetons d'API, suppression du compte, et une FAQ (temps de réponse, « je ne trouve pas », erreurs courantes).
- `docs/guide-administrateur.md` : tableau de bord et alertes, utilisateurs, documents, achats, journal, tarifs et coûts IA, commandes utiles (ai:check, rattrapages, démonstration), et ce qui est journalisé.
- Captures si elles aident, avec des données fictives seulement (compte de démonstration), rangées dans le dépôt seulement si elles ne montrent aucune donnée personnelle.

Compte rendu : `docs/comptes-rendus/26.3.md`

---

## - [x] 26.4 Code commenté

État : terminée le 31/12/2026, PR #119 · Difficulté : moyenne

- Relecture des commentaires du code applicatif (`app/`, commandes, jobs, configuration) : chaque classe importante a un commentaire qui dit son rôle ; les commentaires expliquent le **pourquoi** des choix non évidents (sécurité, arrondis, ordre des verrous, retenue du flux…), pas le **quoi** que le code dit déjà.
- Retirer les commentaires faux, périmés ou en double ; aucune modification du comportement.
- Liste dans le compte rendu des fichiers relus et de ce qui a été ajouté ou retiré.

Tests : suite complète au format CI, Pint, Larastan (aucun changement de comportement).

Compte rendu : `docs/comptes-rendus/26.4.md`

---

## - [x] 26.5 Support de présentation

État : terminée le 01/01/2027, PR #121 · Difficulté : moyenne · Dépend de : 26.1

- Le format du support est à décider avec Bezout avant de commencer.
- Contenu proposé : le problème et la solution, la démonstration (renvoi au guide `docs/demo.md`), l'architecture, la chaîne RAG, les mesures (avec les choix rejetés et pourquoi), la sécurité et la vie privée, la facturation électronique, le déploiement continu, les limites et les évolutions possibles (reclassement des passages, fournisseur d'IA en ligne en option).
- Une durée cible et le nombre de diapositives selon le temps de soutenance.

Compte rendu : `docs/comptes-rendus/26.5.md`
