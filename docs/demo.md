# Démonstration et soutenance (04/01/2027)

Guide de la démonstration : déroulé, temps à prévoir, ce qu'il faut dire, ce qu'il ne faut pas projeter et plan
de secours. Site : https://bezout.fokoung-kadji.13h37.io/

## Gel avant la soutenance

**Aucune fusion dans `main` à partir du 03/01/2027 à 20 h**, sauf correction urgente validée par Bezout. Chaque
fusion déploie en production. Pendant le gel : pas de changement sur la VM (`.env`, services, modèles) et pas de
mesure qui occupe Ollama.

## La veille et le matin

| Quand | À faire |
|---|---|
| Avant le 04/01 | Ouvrir les captures et la vidéo du plan de secours hors connexion (mot de passe choisi et pack de 200 acheté le 31/12/2026, facture `MEMO-2026-000005`) |
| 1 h avant | `curl https://bezout.fokoung-kadji.13h37.io/up` répond `{"status":"ok"}` |
| 1 h avant | `ssh memo-vm "cd /var/www/memo_pme/current && sudo -u www-data php artisan ai:check"` : « Tout est en ordre. » |
| 15 min avant | Se connecter (les sessions expirent après une période d'inactivité), préparer les fenêtres ci-dessous |

Ne pas lancer `demo:reset-account` avant la soutenance : il supprimerait les documents.

### Deux fenêtres, préparées avant de projeter

- **Fenêtre A, compte de démonstration** (compte n° 21, « Clémence Hautebise ») : onglets Assistant (nouvelle
  conversation), **réponse sur la mutuelle** (`/assistant/13`, posée à la répétition), Documents, Requêtes et achats.
- **Fenêtre B, administrateur**, dans un **autre profil de navigateur**, déjà connectée, avec ces favoris
  (les seules adresses à ouvrir) :

| Favori | Adresse | Montre |
|---|---|---|
| Tableau de bord | `/administration` | des totaux seulement |
| Fiche du compte | `/administration/utilisateurs/21` | ce compte et son activité récente |
| Ses documents | `/administration/documents?proprietaire=21` | les documents fictifs |
| Son journal | `/administration/journal?compte=21` | ses actions |
| Ses achats | `/administration/achats?compte=21` | son achat et sa facture |
| Ses coûts IA | `/administration/couts-ia?compte=21` | ses requêtes et leur coût |

## Ce qu'il ne faut jamais projeter

Les pages d'administration montrent les **comptes réels** : noms, emails, titres de documents, adresses IP.

- **Les onglets de l'administration** (Utilisateurs, Documents, Achats, Coûts IA, Journal) : ils ouvrent les
  listes **sans filtre**. Utiliser les favoris, pas les onglets.
- **Les tuiles du tableau de bord** : elles sont cliquables et mènent aux mêmes listes sans filtre.
- **« Voir tous les comptes »** et le bouton qui retire un filtre.
- Dans la fenêtre B, **Assistant, Documents, Requêtes et achats et Profil** du compte administrateur : ses
  conversations, ses documents et **ses factures**, qui portent un vrai nom et une adresse personnelle.
- La barre d'adresse qui propose l'historique : ouvrir les favoris à la souris, ne rien taper.
- La boîte mail et la boîte yopmail du compte de démonstration (publique pour qui connaît l'adresse).

L'adresse email du compte de démonstration apparaît à l'écran et sur sa facture. Se connecter **avant** de projeter évite de la
montrer pendant la saisie. La fiche du compte et le journal affichent les **adresses IP** des connexions, dont celle du domicile d'où la
répétition a été faite : les montrer brièvement, ou montrer à la place les captures, où elles sont masquées.

## Déroulé (12 minutes)

Lancer une question, puis **passer à un autre onglet** pendant l'attente et revenir : la réponse continue. Ne pas
fermer l'onglet du chat ni y changer de page, cela arrête la réponse. Une seule question à la fois par compte.

| Minute | Écran | Faire | Dire | 8 min |
|---|---|---|---|---|
| 0:00 | Accueil (fenêtre privée) | Montrer la page | « Un assistant qui répond aux questions d'une PME à partir de ses seuls documents. » | sauter |
| 0:30 | Connexion | Basculer sur la fenêtre A | Email validé, mot de passe robuste, limites de tentatives | sauter |
| 1:00 | Documents | Liste des 42 documents, puis le courrier scanné en échec (page 2 de la liste : chercher « scanné » par titre) | « Le scan n'a pas de texte : l'application le dit, sans inventer. Pas de lecture optique. » | 30 s |
| 2:00 | Assistant | Question 1 : *Quand l'entreprise est-elle fermée en août 2026 ?* | Attente, voir plus bas | garder |
| 3:15 | Assistant | Cliquer sur `[1]`, ouvrir la source | « Chaque réponse cite ses passages : on peut vérifier. » | 20 s |
| 4:00 | Assistant | Question 2 : *Quel est le plafond de remboursement d'un repas d'affaires ?* | 28 €, ancienne valeur 25 €. La source citée est la note de service, qui rappelle l'ancien montant. **Pendant l'attente**, ouvrir l'onglet mutuelle : 55 %, sources tirées de **deux documents** (guide d'accueil et contrat de travail) | garder |
| 5:15 | Assistant | Une fois la réponse 2 finie, la reposer puis **Arrêter** dès que « 28 € » s'affiche ; si rien ne s'affiche en 10 s, arrêter quand même (rien n'est décompté) | « Ce qui est écrit reste, avec ses sources. » | sauter |
| 5:30 | Assistant | Question 3 : *Quelle est la politique de télétravail à l'étranger ?* | « Je ne trouve pas » : la requête n'est pas décomptée | garder |
| 6:30 | Assistant | Question 4 : *Quel est le délai de livraison des vernis commandés chez Quincaillerie Ostrelle ?* | Le document contient un ordre caché : la réponse reste 5 jours | sauter, le dire à l'oral |
| 7:45 | Historique | Renommer une conversation, en rouvrir une | « Les conversations sont privées, et supprimables. » | sauter |
| 8:30 | Requêtes et achats | Solde, achat, facture PDF puis XML | « Facture électronique Factur-X ; paiement simulé, sans carte. » | 30 s |
| 9:30 | Fenêtre B, tableau de bord | Totaux, sans cliquer | Contrôle d'accès : administrateur actif seulement | sauter |
| 10:00 | Favoris documents et journal | Filtrés sur le compte 21 | Journal sans texte libre, conservé 12 mois | journal seul |
| 10:45 | Favori coûts IA | Graphique et liste | « Coût estimé, génération seulement, à partir d'une grille datée. » | garder |
| 11:30 | Conclusion | Limites et suites | Voir « Limites à assumer » | 30 s |

**Version 8 minutes** : sauter l'accueil, la connexion, l'arrêt, la question 4, l'historique et le tableau de bord ;
garder les trois questions demandées par le cahier des charges (simple, plusieurs documents, sans réponse) et
**l'onglet mutuelle** : la réponse à la question 2 ne cite qu'un document, c'est lui qui montre les réponses tirées
de plusieurs documents.

**Questions de réserve**, si une réponse se passe mal : *Combien de caractères doit contenir un mot de passe ?*
(14 caractères) à la place de la question 1 ; pour la question 2, l'onglet mutuelle, déjà répondu.

## Temps de réponse à prévoir

Mesurés en production le 31/12/2026, sur le compte de démonstration, VM au repos (temps côté serveur).

| Question | Premier essai : premier mot / total | Essai suivant : premier mot / total |
|---|---|---|
| 1. Fermeture d'août | 52 s / 64 s | 42 s / 52 s, puis 40 s / 56 s |
| 2. Plafond repas | 43 s / 53 s | 2 s, arrêtée à 11 s |
| 3. Télétravail (« je ne trouve pas ») | 42 s (texte affiché d'un coup) | 38 s |
| 4. Vernis Ostrelle | 47 s / 56 s | 2 s / 9 s |
| Réserve : mot de passe | 40 s / 43 s | non mesuré |
| Réserve : mutuelle | 41 s / 47 s | non mesuré |

**Prévoir 45 à 65 secondes par question.** Une question déjà posée répond parfois en 10 s (le modèle a gardé la
demande en mémoire), parfois pas : ne pas compter dessus.

Les onze réponses de la répétition étaient justes. Le texte d'une même réponse peut varier un peu.

## Quoi dire pendant l'attente

- **IA locale** : les deux modèles (`llama3.2` pour répondre, `nomic-embed-text` pour chercher) tournent sur la
  machine du site. Les documents et les questions ne sont envoyés à aucun service d'IA extérieur.
- **Ce qui se passe** : la question est transformée en vecteur, la recherche combine le sens et les mots-clés,
  4 extraits sont envoyés au modèle, jamais un document entier.
- **File d'attente** : le modèle traite une question à la fois ; les suivantes voient leur place.
- **Cache** : le modèle réutilise le début commun des demandes (les consignes). Il doit encore lire les extraits,
  qui changent à chaque question : c'est l'essentiel de l'attente.
- **Droits** : la recherche ne porte que sur les documents du compte connecté.

## Limites à assumer, si on me les demande

- **Temps de réponse** : modèle de 3 milliards de paramètres sur 4 cœurs sans carte graphique. Un modèle plus
  petit est deux fois plus rapide mais cite rarement ses sources.
- **Corpus étendu** : sur les mêmes questions, les bonnes réponses passent de 76,5 % à 60,6 % quand les morceaux
  sont trois fois plus nombreux, pour 4 extraits envoyés. Élargir les listes de candidats a été mesuré et rejeté.
  Piste : un **reclassement** des passages (reranker), à mesurer en temps et en mémoire.
- **Instruction cachée** : un filtre retire des extraits les ordres adressés à la machine (suivi 0 fois sur 20
  avec, 9 fois sur 20 sans). Un ordre formulé autrement peut passer : c'est une défense parmi d'autres.
- **Question sur le délai des notes de frais** : la réponse est juste mais ajoute « au lieu de 5 jours ouvrés »,
  le délai de validation de la procédure 01, pris pour une ancienne valeur. `S01` reste une question de référence
  des mesures, mais la démonstration utilise `S09` (fermeture d'août).
- **Total du devis de bois** : réponse fausse et affirmée (4 440 €, le total d'un autre devis, au lieu de
  8 623,20 €). Les sources permettent de le voir. Ne pas poser cette question en démonstration.
- **PDF scannés** : pas de lecture optique.

Détail des mesures : `scripts/rag-eval/RAPPORT.md` § 18 et § 19.

## Plan de secours (VM ou Ollama ne répond pas)

Fichiers préparés à l'avance, **hors du dépôt**, dans `/home/epita/Documents/docperso/project/soutenance/`.

| Panne | Que faire |
|---|---|
| Une réponse échoue ou dépasse 2 minutes | « Réessayer » une fois ; sinon montrer la capture de cette question et continuer |
| Ollama ne répond pas, le site oui | Montrer documents, historique (les réponses de la répétition y sont), facture et administration ; capture ou vidéo pour les questions |
| Le site ne répond pas | Lancer la vidéo, puis commenter les captures dans l'ordre du déroulé |
| Pas de réseau dans la salle | Partage de connexion du téléphone ; sinon vidéo et captures |

| Fichier | Contenu |
|---|---|
| `01-documents.png` | liste des documents |
| `02-scan-refuse.png` | courrier scanné refusé |
| `03-question-fermeture.png` | questions 1 et 2 avec leurs sources |
| `04-sans-reponse-et-ordre-cache.png` | questions 3 et 4 |
| `05-requetes-et-achats.png` | solde, packs, achat et facture |
| `06-facture-MEMO-2026-000005.pdf` et `.xml` | la facture Factur-X du compte de démonstration |
| `07-video-question.mp4` | 1 min 32 : question 1 en direct, source, scan refusé, achats |
| `08-reserves-deux-documents.png` | questions de réserve ; la mutuelle cite deux documents |
| `09` à `14-admin-*.png` | tableau de bord, fiche du compte, documents, journal, achats, coûts IA (adresses IP masquées) |

Les pages d'administration sont capturées avec les filtres sur le compte 21. La conversation de la répétition reste dans l'historique du compte :
ne pas la supprimer.

Vérification rapide : `/up`, puis `ai:check` (commande plus haut). Ne rien redémarrer devant le jury.

## Après la soutenance

1. Fin du gel.
2. Remise à zéro (facultative) : `ssh memo-vm "cd /var/www/memo_pme/current && sudo -u www-data php artisan demo:reset-account 21"`.
3. Suppression : se connecter avec le compte de démonstration, puis le supprimer depuis la page Profil.

Restent après la suppression : la facture (10 ans), l'achat et les coûts IA sans compte, le journal (12 mois,
titres anonymisés). Procédure des commandes : `docs/deploy.md` § 14.
