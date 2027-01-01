# Documentation de Mémo_PME

## Dans quel ordre lire

1. [`architecture.md`](architecture.md) : le projet, ses schémas, la chaîne RAG, les choix, les mesures et les limites.
2. [`demo.md`](demo.md) : le déroulé de la démonstration et le plan de secours.
3. Puis selon le besoin : le tableau ci-dessous.

## Tous les documents

| Document | Contenu | Pour qui |
|---|---|---|
| [`architecture.md`](architecture.md) | vue d'ensemble, déploiement, chaîne RAG, choix et limites | jury, nouveau développeur |
| [`guide-utilisateur.md`](guide-utilisateur.md) | déposer, demander, lire les sources, acheter, questions fréquentes | utilisateur |
| [`guide-administrateur.md`](guide-administrateur.md) | tableau de bord, comptes, documents, journal, coûts, commandes | administrateur |
| [`ai.md`](ai.md) | couche IA en détail : réglages, erreurs, recherche, chat, coûts | développeur |
| [`security.md`](security.md) | mesures de sécurité et vie privée, points laissés de côté | jury, développeur |
| [`database.md`](database.md) | schéma de la base, règles de suppression, recherche vectorielle | développeur |
| [`api.md`](api.md) | guide de l'API REST | utilisateur de l'API |
| [`openapi.yaml`](openapi.yaml) | description de l'API au format OpenAPI | outils |
| [`facturation.md`](facturation.md) | factures électroniques Factur-X : analyse, choix, vérifications | jury, développeur |
| [`deploy.md`](deploy.md) | installation sur le serveur, déploiement continu, retour arrière, dépannage | exploitant |
| [`demo.md`](demo.md) | démonstration de la soutenance | auteur du projet |
| [`presentation/memo_pme-soutenance.pdf`](presentation/memo_pme-soutenance.pdf) | diapositives de la soutenance | jury |
| [`legal.md`](legal.md) | sources des pages légales du site | développeur |
| [`comptes-rendus/`](comptes-rendus/) | comptes rendus des tâches récentes : fait, comment, choix, limites | suivi du projet |
| [`reste_taches/`](reste_taches/) | suivi des tâches découpées | suivi du projet |

## Mesures, hors de `docs/`

- [Choix du modèle de génération](../scripts/llm-bench/RAPPORT.md)
- [Découpage, recherche et réponses](../scripts/rag-eval/RAPPORT.md)
- [Corpus fictif de démonstration](../demo/corpus/README.md)
