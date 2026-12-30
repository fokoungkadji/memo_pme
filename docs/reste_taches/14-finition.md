# Tâche 14 : design responsive, ergonomie et finition

Découpage du 30/12/2026. Ce fichier remplace la page Notion de la tâche 14 tant que Notion n'accepte plus la création de contenu.

## Règle de mise à jour (pour Claude Code)

Quand une sous-tâche est finie (PR fusionnée, CI verte, `/up` vérifié) :

1. Écris son compte rendu complet dans `docs/comptes-rendus/14.N.md` (par exemple `14.1.md`). Il contient :
   - **Ce qui a été fait** : ce qui est livré, PR, commit, déploiement ;
   - **Comment** : l'approche technique, les vues, composants, routes et textes créés ou modifiés, le déroulé ;
   - **Justification des choix** : chaque décision, les solutions écartées et pourquoi ;
   - **Fichiers touchés** : la liste des fichiers créés, modifiés ou supprimés, avec une ligne sur le rôle de chacun ;
   - **Tests et vérifications** : tests ajoutés, recette Chrome, mesures ;
   - **Limites et non testé** : ce qui reste imparfait ou n'a pas été vérifié.
2. Dans ce fichier, coche la case de la sous-tâche (`- [x]`) et remplace `État : à faire` par `État : terminée le JJ/MM/AAAA, PR #NN`.
3. Ne modifie rien d'autre dans ce fichier, et ne touche pas aux sous-tâches suivantes.

Quand toutes les sous-tâches sont cochées, passe la tâche 14 à « Terminé » dans Notion (changer l'état fonctionne encore).

## Ce que demande le cahier des charges

- Tester sur mobile, tablette et ordinateur.
- Parcours clairs, messages compréhensibles.
- Barème : ergonomie (5 points) et responsive (5 points).

## Contexte

- La tâche a été repoussée le 23/12/2026 après l'interface du chat (tâche 21), pour faire la finition une seule fois sur toutes les pages.
- Relevé lors de la recette du 21/12/2026 : la page d'accueil est encore celle de Laravel, en anglais (« Let's get started »).
- La barre latérale et le mode sombre existent (tâche 12.5). Les garde-fous existent : ThemeContrastTest, ResponsiveGridTest, DesignTokensTest, FrenchTypographyTest, FrenchQuotesTest, CspTest.
- Le vendeur est fictif : « Mémo_PME Démonstration (société fictive) ».

## Règles communes à toutes les sous-tâches

- Une branche et une PR par sous-tâche, aucune nouvelle dépendance Composer ou npm sans accord explicite de Bezout.
- Skills laravel-tdd et laravel-security ; Pint, Larastan et la suite complète au format CI doivent passer.
- Textes en français, typographie française (espaces insécables, guillemets « … »), couleurs par variables `--mp-*` dans les deux thèmes avec leurs paires dans ThemeContrastTest, aucun style en ligne ni script contraire à la CSP.
- Aucune donnée inventée présentée comme réelle : pas de faux avis, faux clients, faux chiffres ou faux logos sur les pages publiques.
- Aucune écriture en production en dehors du déploiement normal sans l'accord de Bezout.
- Avant chaque fusion : vérifier que le `.env` de production n'a besoin d'aucune nouvelle variable obligatoire ; s'il en faut une, demander à Bezout avant.
- Fusion autorisée sans redemander dès que la CI est verte (déploiement normal). `/code-review` avant chaque fusion.
- Après chaque fusion : `/up`, CLAUDE.md, documentation, compte rendu complet dans `docs/comptes-rendus/14.N.md`, puis état mis à jour dans ce fichier.
- Proposer le plan de chaque sous-tâche avant de coder.

---

## - [x] 14.1 Vraie page d'accueil

État : terminée le 30/12/2026, PR #88 · Difficulté : moyenne

- Remplacer la page d'accueil de Laravel par une page d'accueil Mémo_PME en français, cohérente avec le reste de l'application (mêmes couleurs, polices et composants, clair et sombre).
- Contenu : ce que fait Mémo_PME (déposer ses documents, poser des questions en langage naturel, réponses avec sources), comment ça marche en quelques étapes, ce qui protège les données (IA locale, données privées par compte), les offres, et des boutons d'inscription et de connexion.
- Les offres et leurs prix viennent du catalogue existant (configuration), jamais écrits en dur dans la vue.
- Utilisateur déjà connecté : proposer d'aller au tableau de bord ou à l'assistant.
- Pied de page : nom du vendeur fictif, liens vers les pages légales (14.2), mention que c'est un projet de démonstration.
- Titre de page, description et balises de partage cohérents ; une seule balise h1.

Tests : page affichée pour un invité et pour un connecté, prix lus dans le catalogue, liens présents, aucun texte en anglais restant, garde-fous existants verts.

Recette Chrome : clair et sombre, 1280 px, 768 px et 375 px, clavier seul, arbre d'accessibilité, console sans erreur CSP, temps de chargement raisonnable.

Compte rendu : `docs/comptes-rendus/14.1.md`

---

## - [x] 14.2 Pages légales

État : terminée le 30/12/2026, PR #90 · Difficulté : moyenne

- Vérifier d'abord ce qui existe déjà (mentions légales, conditions générales de vente, politique de confidentialité, cookies) et le dire.
- Créer ou compléter ce qui manque, en français, en précisant clairement qu'il s'agit d'un projet de démonstration avec un vendeur fictif.
- La politique de confidentialité décrit ce que fait vraiment l'application, d'après `docs/security.md` : données collectées, durées de conservation (dont les factures pendant 10 ans), IA locale sans envoi à un tiers, suppression du compte, journal, cookies réellement utilisés.
- Liens depuis le pied de page, l'inscription et la page de paiement si c'est pertinent.
- Ne rien affirmer de juridique qui ne soit pas vérifié : si une obligation est citée, donner sa source officielle consultée et datée.

Tests : pages accessibles sans connexion, liens présents, garde-fous de typographie.

Recette Chrome : clair et sombre, 1280 px et 375 px, clavier seul.

Compte rendu : `docs/comptes-rendus/14.2.md`

---

## - [x] 14.3 Parcours d'un nouvel utilisateur et textes

État : terminée le 30/12/2026, PR #92 · Difficulté : moyenne

- Temps 1 : parcourir toute l'application comme un nouvel utilisateur, sans rien corriger : inscription, email de validation, connexion, mot de passe oublié, profil, premier dépôt de document, indexation, première question, sources, historique, achat, factures, suppression du compte. Puis l'espace admin.
- Relever : textes peu clairs ou incohérents, termes techniques visibles, messages d'erreur peu utiles, états vides, états de chargement absents ou trompeurs, boutons dont le libellé ne dit pas ce qu'ils font, emails.
- S'arrêter et montrer la liste à Bezout avec une proposition pour chaque point.
- Temps 2 : corrections après son accord, avec un test quand c'est testable.

Compte rendu : `docs/comptes-rendus/14.3.md`

---

## - [x] 14.4 Recette finale de toute l'interface

État : terminée le 30/12/2026, PR #94 · Difficulté : moyenne · Dépend de : 14.1 à 14.3

- Temps 1 : recette stricte de toutes les pages, sans rien corriger, liste numérotée OK/KO avec une capture par KO. S'arrêter et montrer la liste à Bezout.
- À couvrir : toutes les pages publiques, utilisateur et admin, en clair ET en sombre, à 1280 px, 768 px et 375 px (dont le sombre à 1280 px et le clair à 768 px, notés comme non testés lors de recettes précédentes), clavier seul, arbre d'accessibilité de Chrome, zoom équivalent à 200 % et 400 % (640 px et 320 px de large), cibles tactiles, prefers-reduced-motion, console et réseau sans erreur.
- Temps 2 : corrections après son accord, avec un test quand c'est testable, puis rejeu des KO.
- Vérification en production en lecture seule, et toute écriture seulement avec l'accord de Bezout.

Compte rendu : `docs/comptes-rendus/14.4.md`
