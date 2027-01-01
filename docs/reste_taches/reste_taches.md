# Mémo_PME — Tâches restantes

Mis à jour le 01/01/2027. Soutenance le 04/01/2027, gel des fusions dans `main` à partir du 03/01/2027 à 20 h. Ce fichier remplace le tableau Notion tant que l'espace n'accepte plus la création de contenu (blocs gratuits épuisés depuis le 26/12/2026). Les états des tâches existantes peuvent encore être changés dans Notion.

## Où en est le projet

| Tâche | État |
|---|---|
| 1 à 13, 15 à 19 | Terminées |
| 14 (finition) | Terminée (voir `14-finition.md`) |
| 20.1 à 20.8 (RAG) | Terminées |
| 21.1 à 21.5 (interface du chat) | Terminées |
| 22 (coûts IA) | Terminée (voir `22-couts-ia.md`) |
| 23 (facture XML) | Terminée (voir `23-facture-xml.md`) |
| 25 (corpus de démonstration) | Terminée (voir `25-corpus-demo.md`) |
| 26 (documentation et présentation) | Terminée (voir `26-documentation.md`) |
| 27 (bonus) | Pas commencée, seulement s'il reste du temps avant le gel |
| 24 et 24.5 (HTTPS, déploiement automatique) | Terminées |

Les comptes rendus des tâches faites après le 26/12 sont dans `docs/comptes-rendus/` (20.7, 20.8, 21.1 à 21.5, 22.1 à 22.6, 23.1 à 23.5, 14.1 à 14.4, correctifs de sécurité). Chaque tâche découpée a son fichier de suivi dans `docs/reste_taches/`.

## À faire, dans l'ordre

### 22. Suivi des tokens et des coûts IA — terminée

Grille tarifaire, coût figé à chaque requête, page Coûts IA, graphique, export CSV, API, recette stricte. Détail dans `22-couts-ia.md`.

### 23. Facture électronique XML conforme — terminée

Factur-X (PDF/A-3 avec XML CII EN 16931) après chaque achat, validée par veraPDF et Mustang, recette stricte. Détail dans `23-facture-xml.md`.

### 14. Finition — terminée

Page d'accueil, pages légales, parcours d'un nouvel utilisateur, recette finale de toute l'interface. Détail dans `14-finition.md`.

### 25. Corpus de démonstration (terminée)

Extension du corpus à au moins 50 pages, réévaluation complète du RAG, compte de démonstration en production et guide de soutenance. Détail dans `25-corpus-demo.md`.

### 26. Documentation et présentation (terminée)

Architecture et RAG, installation, guides utilisateur et administrateur, code commenté, support de présentation. Détail dans `26-documentation.md`.

### 27. Bonus

- Stripe Sandbox, 2FA, Swagger, Docker, tests… Seulement s'il reste du temps avant le gel, et sans risque pour la démonstration.

### Autres

- Test de redémarrage de la VM, un jour calme.

## Tâche refusée par Notion, à recréer quand l'offre éducation sera active

**RAG 20.8 : temps de réponse** — faite et terminée (PR #58 et #59), compte rendu dans `docs/comptes-rendus/20.8.md`. Il suffira de recréer sa page avec l'état « Terminé ».

## Limites connues, assumées et documentées

- Premier mot à 35-45 s en production : lecture des extraits à environ 20 tokens/s sur le processeur de la VM. Seuls un modèle plus petit ou un GPU iraient vraiment plus vite (choix : rester sur llama3.2).
- Arrêt avant le premier mot pris en compte au premier morceau reçu (environ 7 s).
- S02 (préavis du contrat de maintenance) : le bon passage n'entre pas dans les 4 extraits.
- Y01 : le modèle choisit parfois l'ancien plafond.
- Refus et « [1] » parasites parfois ajoutés en fin de réponse : gardés exprès, car retirer un refus peut cacher un doute réel (cas T04) ou un manque légitime (cas M05).
- Questions à plusieurs documents et lecture de tableaux encore fragiles.

## Règles à respecter

- Jamais de secret dans la conversation : les clés sont collées par Bezout lui-même dans les fichiers.
- Ne jamais utiliser les documents personnels (`~/Documents/docperso/doc`).
- En production : aucune écriture en dehors du déploiement normal sans accord explicite ; ne jamais arrêter Ollama.
- Supprimer des lignes du journal seulement si leur origine est certaine.
- La clé de GitHub Actions est celle de l'utilisateur `deploy`, jamais celle de `root`.
- Pas de champ de carte bancaire.
