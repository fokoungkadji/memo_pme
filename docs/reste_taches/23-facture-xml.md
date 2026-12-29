# Tâche 23 : facture électronique XML conforme

Découpage du 29/12/2026. Ce fichier remplace la page Notion de la tâche 23 tant que Notion n'accepte plus la création de contenu.

## Règle de mise à jour (pour Claude Code)

Quand une sous-tâche est finie (PR fusionnée, CI verte, `/up` vérifié) :

1. Écris son compte rendu complet dans `docs/comptes-rendus/23.N.md` (par exemple `23.1.md`). Il contient :
   - **Ce qui a été fait** : ce qui est livré, PR, commit, déploiement ;
   - **Comment** : l'approche technique, les classes, tables, routes et composants créés ou modifiés, le déroulé ;
   - **Justification des choix** : chaque décision, les solutions écartées et pourquoi ;
   - **Fichiers touchés** : la liste des fichiers créés, modifiés ou supprimés, avec une ligne sur le rôle de chacun ;
   - **Tests et vérifications** : tests ajoutés, recette Chrome, validations ;
   - **Limites et non testé** : ce qui reste imparfait ou n'a pas été vérifié.
2. Dans ce fichier, coche la case de la sous-tâche (`- [x]`) et remplace `État : à faire` par `État : terminée le JJ/MM/AAAA, PR #NN`.
3. Ne modifie rien d'autre dans ce fichier, et ne touche pas aux sous-tâches suivantes.

Quand toutes les sous-tâches sont cochées, passe la tâche 23 à « Terminé » dans Notion (changer l'état fonctionne encore).

## Ce que demande le cahier des charges

Générer une facture électronique XML conforme (par exemple au format Factur-X ou UBL) après chaque achat.

## Contexte

- Les achats de crédits et les factures existent déjà (modèle `Invoice` immuable, téléchargement par l'utilisateur et par l'admin avec `AdminDownloadInvoiceController`, page admin des achats). La 23.1 commence par relire tout ce qui existe.
- Formats possibles, tous fondés sur la norme européenne EN 16931 :
  - **UBL 2.1** : un fichier XML seul ;
  - **CII** (UN/CEFACT Cross Industry Invoice) : un fichier XML seul ;
  - **Factur-X** : un PDF/A-3 lisible par un humain, avec le XML CII intégré dedans.
- Le vendeur (Mémo_PME) est fictif : ses informations légales viennent de la configuration, avec des valeurs de démonstration clairement fictives. Ne jamais utiliser l'identité (SIREN, numéro de TVA, adresse) d'une entreprise réelle.

## Règles communes à toutes les sous-tâches

- Une branche et une PR par sous-tâche, aucune nouvelle dépendance Composer ou npm sans accord explicite de Bezout.
- Skills laravel-tdd et laravel-security ; Pint, Larastan et la suite complète au format CI doivent passer.
- Montants en nombres entiers (centimes), jamais en nombres à virgule flottante. Les règles d'arrondi de la TVA suivent EN 16931 et sont testées.
- Une facture émise ne change jamais : le XML est produit à partir des données figées de la facture, pas des données actuelles du compte.
- Le XML est construit avec une API XML (DOM ou XMLWriter), jamais par concaténation de chaînes ; tout texte venant d'un utilisateur est échappé.
- Accès : un utilisateur ne voit que ses factures ; l'admin selon les règles déjà en place pour les factures. Même code de refus que l'existant.
- Aucune écriture en production en dehors du déploiement normal sans l'accord de Bezout.
- Avant chaque fusion : vérifier que le `.env` de production n'a besoin d'aucune nouvelle variable obligatoire ; s'il en faut une, demander à Bezout avant.
- Fusion autorisée sans redemander dès que la CI est verte (déploiement normal).
- Après chaque fusion : `/up`, CLAUDE.md, documentation, compte rendu complet dans `docs/comptes-rendus/23.N.md`, puis état mis à jour dans ce fichier.
- Proposer le plan de chaque sous-tâche avant de coder.

---

## - [x] 23.1 Analyse et choix du format

État : terminée le 29/12/2026, PR #77 · Difficulté : moyenne

Pas de code applicatif dans cette sous-tâche : un document de décision, `docs/facturation.md`.

- Relire l'existant : achats, factures, numérotation, TVA, informations du vendeur et de l'acheteur, PDF éventuel, téléchargements, tests.
- Lister les champs obligatoires d'EN 16931 et, pour chacun, d'où il viendra (donnée existante, configuration, donnée à ajouter). Faire ressortir les données manquantes (par exemple adresse de l'acheteur, identifiants légaux du vendeur, mode de paiement).
- Comparer UBL, CII et Factur-X pour ce projet : difficulté, validation possible sans nouvelle dépendance, intérêt pour l'utilisateur, faisabilité d'un PDF/A-3 avec les outils déjà présents. Recommander un format.
- Proposer la stratégie de validation :
  - validation par schéma XSD (DOMDocument::schemaValidate de PHP, fichiers XSD officiels rangés dans le dépôt avec leur source et leur licence) ;
  - règles métier Schematron EN 16931 : elles demandent un processeur XSLT 2 que PHP n'a pas ; proposer une vérification hors application (validateur officiel ou outil en ligne de commande, en recette seulement, jamais comme dépendance du projet).
- Dire ce qui se passe pour les factures déjà émises (génération rétroactive ou non) et pour un remboursement éventuel (avoir), sans forcément le faire.
- Si la réforme française de la facturation électronique est citée, la décrire d'après une source officielle consultée, avec la date de consultation.

S'arrêter et montrer le document à Bezout avant la 23.2.

Compte rendu : `docs/comptes-rendus/23.1.md`

---

## - [x] 23.2 Données manquantes de la facture

État : terminée le 29/12/2026, PR #79 · Difficulté : moyenne · Dépend de : 23.1

- Ajouter les données manquantes relevées en 23.1 : informations légales du vendeur en configuration (valeurs de démonstration fictives par défaut), données de l'acheteur nécessaires à EN 16931, figées dans la facture au moment de l'achat.
- Saisie par l'utilisateur si une donnée de l'acheteur est nécessaire (par exemple une adresse de facturation), avec validation et messages en français.
- Migration sans perte pour les factures existantes ; une facture émise reste immuable.

Tests : données figées à l'achat, modification du compte sans effet sur une facture émise, validation des saisies, migration aller-retour.

Recette Chrome si un formulaire est ajouté : clair et sombre, 1280 px et 375 px, clavier seul.

Compte rendu : `docs/comptes-rendus/23.2.md`

---

## - [x] 23.3 Génération du XML conforme

État : terminée le 29/12/2026, PR #82 · Difficulté : difficile · Dépend de : 23.2

- Classe de génération du format choisi en 23.1, à partir des données figées de la facture.
- Totaux, ventilation de la TVA, arrondis et identifiants conformes à EN 16931.
- Validation XSD dans les tests ; fichier de référence (« golden file ») pour une facture type.
- Vérification Schematron EN 16931 faite une fois hors application sur quelques factures types (y compris des cas limites : plusieurs lignes si possible, montant avec arrondi, caractères spéciaux dans un nom), résultat noté dans le compte rendu.

Tests : chaque champ obligatoire présent, arrondis, caractères spéciaux et tentative d'injection XML échappés, validation XSD, fichier de référence.

Compte rendu : `docs/comptes-rendus/23.3.md`

---

## - [x] 23.4 Facture XML après chaque achat et téléchargement

État : terminée le 29/12/2026, PR #84 · Difficulté : moyenne · Dépend de : 23.3

- Le XML est produit après chaque achat (ou à la demande à partir des données figées, selon le choix de 23.1), sans jamais bloquer l'achat en cas d'erreur de génération (erreur signalée et rejouable).
- Téléchargement par l'utilisateur (page de ses achats) et par l'admin, avec un nom de fichier clair et le bon type de contenu.
- Si Factur-X est retenu : PDF/A-3 avec le XML intégré, selon ce que 23.1 a jugé faisable.
- Factures déjà émises : traitement décidé en 23.1 ; une éventuelle génération en production passe d'abord par un mode à blanc montré à Bezout.
- Journal : ligne sans donnée sensible si c'est cohérent avec les autres téléchargements.
- `docs/api.md` et `docs/openapi.yaml` si une route d'API est ajoutée.

Tests : génération après achat, échec de génération sans effet sur l'achat, téléchargement par le propriétaire, refus pour un autre compte et selon les règles admin, nom et type du fichier.

Recette Chrome : achat, téléchargement, ouverture du fichier, clair et sombre, 1280 px et 375 px, clavier seul.

Compte rendu : `docs/comptes-rendus/23.4.md`

---

## - [x] 23.5 Recette stricte de la tâche 23

État : terminée le 29/12/2026, PR #86 · Difficulté : moyenne · Dépend de : 23.1 à 23.4

- Temps 1 : recette stricte, sans rien corriger, liste numérotée OK/KO avec une capture ou une preuve par KO. S'arrêter et montrer la liste à Bezout.
- Temps 2 : corrections après son accord, avec un test quand c'est testable, puis rejeu des KO.
- À couvrir : achat de bout en bout, XML validé (XSD et Schematron hors application), factures immuables, téléchargements et droits, données de l'acheteur, clair et sombre, 1280 px, 768 px et 375 px, clavier seul, console et réseau sans erreur.
- Vérification en production seulement avec l'accord de Bezout (compte de test dédié, nettoyage complet, liste exacte de ce qui a été créé et supprimé).

Compte rendu : `docs/comptes-rendus/23.5.md`
