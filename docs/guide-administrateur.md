# Guide administrateur

Pour la personne qui gère la plateforme : les comptes, les documents, les achats, le journal, les coûts de l’IA
et les commandes d’entretien. L’installation du serveur est dans [`deploy.md`](deploy.md) ; l’usage courant dans
le [guide utilisateur](guide-utilisateur.md).

Les captures ont été faites avec des comptes et des documents fictifs.

## Accès

La rubrique **Administration** n’apparaît qu’aux administrateurs actifs, à l’adresse email validée. Le rôle se
donne seulement en ligne de commande, à un compte existant :

```bash
php artisan memo:make-admin adresse@example.com
```

Aucune commande ne retire ce rôle. Le dernier administrateur actif ne peut pas être supprimé.

Les pages d’administration montrent des **données personnelles** (noms, adresses email, titres de documents,
adresses IP) : ne les projetez pas et ne les partagez pas.

## Tableau de bord

![Le tableau de bord, avec une alerte sur un document en attente](captures/admin-tableau-de-bord.png)

Il donne des totaux : comptes, documents, inscriptions et dépôts (7 et 30 jours), connexions échouées et bloquées
(24 heures et 7 jours), achats (paiement simulé), requêtes et coût de l’IA sur 30 jours. La plupart des tuiles
ouvrent la liste correspondante.

### Alertes

| Alerte | Ce qu’elle veut dire | Que faire |
|---|---|---|
| « … attend depuis plus de 10 minutes » | un document attend sa lecture ou sa préparation : le programme qui traite les tâches en arrière-plan (le « worker ») est peut-être arrêté | vérifier le service `memo-queue`, voir [`deploy.md`](deploy.md) § 9 |
| « … sans progrès dans sa préparation » | une préparation commencée n’avance plus depuis 3 minutes | vérifier le worker et lancer `ai:check` |

Le délai de 10 minutes est réglable (`DOCUMENT_INDEXING_WATCH_MINUTES`). `ai:check` signale aussi une
préparation sans progrès (ligne `ATTN`).

## Utilisateurs

La liste se filtre par nom ou email, rôle, statut et validation de l’email. La fiche d’un compte montre ses
informations, ses soldes et ses dernières actions, avec leurs adresses IP.

- **Désactiver ce compte** : la personne est déconnectée partout et ne peut plus se connecter. Ses données sont
  gardées. **Réactiver ce compte** lui rend l’accès.
- **Supprimer ce compte** : il faut recopier son adresse email. Compte, documents et fichiers sont effacés
  définitivement ; le journal reste, sans lien avec le compte, et les factures sont conservées.

Vous ne pouvez ni désactiver ni supprimer votre propre compte depuis cette rubrique.

## Documents

La liste montre les documents de tous les comptes, filtrables par titre ou propriétaire, format, lecture du texte
et préparation de la recherche.

**Ouvrir la fiche d’un document est inscrit au journal** (« Admin : document consulté »), car elle affiche les
informations du document et un aperçu de ses premières lignes. N’ouvrez que ce dont vous avez besoin.

- **Relancer la préparation** : proposé quand le texte est lu et que la préparation est en attente ou en échec ;
- **Supprimer ce document** : définitif, et inscrit au journal.

Les conversations des utilisateurs ne sont pas accessibles à l’administrateur.

## Achats

Tous les achats, filtrables par offre ou acheteur, statut et type. La facture (PDF, et XML quand il existe) se
télécharge depuis la liste : **chaque téléchargement est inscrit au journal**. Le paiement est simulé : aucun
montant n’est encaissé. Une facture émise ne se modifie pas.

## Journal

Les actions importantes, les plus récentes d’abord, en heure de Paris. Filtres : action, email de l’utilisateur,
période et début d’adresse IP. Les lignes sont **conservées 12 mois**, puis supprimées automatiquement.

### Ce qui est journalisé

- connexions, déconnexions, inscriptions, échecs, blocages, tentatives sur un compte désactivé ;
- validation de l’email, mot de passe oublié, réinitialisé ou changé, profil, adresse email, suppression du
  compte ;
- jetons d’API créés et révoqués ;
- dépôt et suppression d’un document, nouvelle lecture ou préparation demandée ;
- question envoyée au modèle d’IA, suppression d’une conversation ;
- achats, paiements échoués, abonnements, facture dont l’envoi par email est abandonné ;
- actions d’administration : désactivation, réactivation, suppression d’un compte, consultation, suppression ou
  relance d’un document, facture téléchargée, prix de l’IA ajouté, export des coûts, rôle donné.

Une ligne porte la date et l’action, et quand ils sont connus le compte, l’adresse IP et la cible. Les actions
faites par l’API portent la mention **API**. Pour un document, son titre est gardé ; il devient « Document
supprimé » quand le compte de son propriétaire est supprimé.

### Ce qui n’est pas journalisé

- le texte des **questions et des réponses**, et le contenu des documents ;
- les questions qui n’atteignent pas le modèle : aucun document prêt, aucun passage trouvé, ou question refusée
  avant traitement (trop longue, trop rapprochée, sans requête disponible) ;
- les mots de passe et les jetons ;
- l’adresse saisie pour un échec de connexion sur un compte inconnu ;
- la consultation des listes et des fiches de comptes (pour les consultations, seule la fiche d’un **document**
  est tracée) ;
- le téléchargement de son document par son propriétaire, et la modification de son titre ou de sa description ;
- le renommage d’une conversation et le choix du thème.

## Tarifs et coûts de l’IA

L’IA tourne sur la machine de l’application : les coûts affichés sont une **estimation de la génération
seulement** (la préparation de la recherche n’est pas comptée), pas une facture.

![La page des tarifs de l’IA](captures/admin-tarifs-ia.png)

**Tarifs IA** : prix en euros par million de tokens (les unités de texte du modèle), par modèle et par date
d’effet. Un changement **ajoute** une ligne, l’historique reste, et le coût des requêtes déjà enregistrées ne
change pas. Un prix nul ou une date passée sont refusés. Une alerte signale un modèle utilisé sans prix : le coût
de ses requêtes reste alors vide.

**Coûts IA** : totaux, graphique par jour (coût ou requêtes), regroupements par jour, par compte et par modèle,
puis la liste des requêtes. Période de 30 jours par défaut, un an au plus. « — » ou un astérisque signalent un
coût inconnu, **jamais compté comme zéro**. **Exporter en CSV** produit une ligne par requête, avec
l’identifiant et l’email du compte : le fichier contient des données personnelles et l’export est journalisé.

## Commandes utiles

Sur le serveur, depuis `/var/www/memo_pme/current`, avec `sudo -u www-data php artisan …`.

### Vérifier l’assistant

| Commande | Effet |
|---|---|
| `ai:check` | configuration, base, modèles, mesure réelle, file d’attente ; doit finir par « Tout est en ordre. » |
| `ai:check --quick` | la configuration et la base seulement, sans appeler l’IA |

`KO` ou `ATTN` demandent une action. La mesure de génération est ignorée quand une question est en cours
(`--force` la fait quand même). Voir [`ai.md`](ai.md).

### Rattrapages

Les commandes marquées « automatique » sont planifiées ; on ne les lance à la main que pour ne pas attendre.

| Commande | Effet | Automatique |
|---|---|---|
| `documents:extract-pending` | relance la lecture des documents oubliés | toutes les 10 min |
| `documents:recover-indexing` | met en échec les préparations bloquées | toutes les 10 min |
| `ai:release-stale-reservations` | rend les requêtes de questions abandonnées | chaque minute |
| `billing:generate-missing-invoices` | refait les factures ou fichiers manquants, renvoie l’email | toutes les 10 min |
| `billing:renew-subscriptions` | renouvelle ou termine les abonnements (simulation) | toutes les heures |
| `documents:index-pending` | prépare les documents lus mais jamais préparés | non |
| `documents:reindex --document=N` (ou `--user=N`, `--all`) | refait la préparation de la recherche | non |
| `documents:reextract --document=N` (ou `--user=N`, `--all`) | relit le fichier, puis refait la préparation | non |
| `ai:compute-costs --dry-run` | compte les requêtes sans coût calculé ; sans `--dry-run`, les calcule | non |

`documents:index-pending`, `documents:reindex` et `documents:reextract` acceptent `--dry-run` : commencez
toujours par là (les deux rattrapages automatiques `documents:…` n’ont pas cette option). `documents:reindex --all` et
`documents:reextract --all` chargent longuement le serveur et ralentissent les réponses.

### Compte de démonstration

| Commande | Effet |
|---|---|
| `demo:import-corpus N` | dépose les documents fictifs dans le compte numéro N (20 par heure : trois passages) |
| `demo:reset-account N` | supprime les documents et les conversations de ce compte ; achats et factures restent |

Les deux demandent une confirmation, acceptent `--dry-run` et refusent un administrateur, un compte désactivé ou
non validé. **`demo:reset-account` est irréversible** : vérifiez le numéro. Détail : [`deploy.md`](deploy.md)
§ 14.

### Autres

| Commande | Effet |
|---|---|
| `memo:make-admin adresse@example.com` | donne le rôle administrateur |
| `ai:drain` puis `ai:drain --release` | ferme puis rouvre la file des questions (déjà fait par le déploiement) |

Aucune sauvegarde n’est automatique : la procédure manuelle est dans [`deploy.md`](deploy.md) § 15.
