# Corpus de démonstration : Ébénisterie Marnavelle (fictive)

**Tout est fictif.** La PME, ses fournisseurs, ses clients, ses salariés, les adresses, les montants et les
dates sont inventés pour la démonstration de Mémo_PME. Chaque document porte la mention « Document fictif
de démonstration », et chaque nom d'entreprise est suivi de « (fictif) » ou « (fictive) ».

Aucun document personnel ni aucun document réel n'est utilisé. Les noms ont été cherchés sur le web (aucun
résultat correspondant) ; cela ne remplace pas une vérification dans le registre du commerce (SIRENE) avant
une diffusion publique.

## La PME

**Ébénisterie Marnavelle (fictive)**, SAS de 38 salariés à Valmorin (ville fictive) : menuiserie et
ébénisterie sur mesure, cuisines et agencements, 3,42 M€ de chiffre d'affaires en 2025.

| Personne (fictive) | Rôle |
|---|---|
| Aldéric Sorvanne | gérant |
| Clémence Hautebise | responsable des ressources humaines |
| Thibaut Marlevoise | chef d'atelier |
| Nolwenn Pergadier | comptabilité |
| Ismaël Tourvel | commercial |
| Perrine Vauquelin | assistante administrative |
| Gautier Brenneval | responsable informatique |

Entreprises (fictives) : Boisenval Négoce (bois), Quincaillerie Ostrelle, Transports Calvéran, SCI
Vallombrelle (bailleur), Maintech Orvalis (maintenance des machines).

## Les 25 documents (`documents/`)

| # | Fichier | Format | Contenu | Particularité |
|---|---|---|---|---|
| 01 | `01-procedure-remboursement-frais.docx` | DOCX | Procédure de remboursement des frais (15/09/2025) | Tableau des plafonds ; repas d'affaires **25 €** |
| 02 | `02-note-service-plafonds-2026.pdf` | PDF | Note de service du 09/03/2026 | **Plus récente** : repas d'affaires **28 €** dès le 01/04/2026 |
| 03 | `03-reglement-interieur.docx` | DOCX | Règlement intérieur | Horaires, sécurité, sanctions |
| 04 | `04-politique-conges.docx` | DOCX | Congés et RTT | Tableau d'ancienneté |
| 05 | `05-contrat-travail-type.pdf` | PDF | Contrat de travail type (CDI) | Tableaux : période d'essai, préavis |
| 06 | `06-contrat-prestataire-maintenance.pdf` | PDF | Contrat de maintenance des machines | Préavis de résiliation **3 mois**, tableau de prix |
| 07 | `07-bail-commercial-atelier.pdf` | PDF | Bail commercial de l'atelier | Congé **6 mois**, loyer 4 250 € |
| 08 | `08-devis-boisenval.pdf` | PDF | Devis du fournisseur de bois | Tableau ; transport 180 € |
| 09 | `09-facture-quincaillerie-ostrelle.pdf` | PDF | Facture de quincaillerie | Tableau ; paiement à 30 jours |
| 10 | `10-facture-transports-calveran.pdf` | PDF | Facture du transporteur | Transport facturé 215 € (écart avec le devis) |
| 11 | `11-conditions-generales-vente.pdf` | PDF | CGV | Acompte, garanties, rétractation |
| 12 | `12-note-fermeture-annuelle-2026.txt` | TXT | Dates de fermeture 2026 | Recoupe la politique de congés |
| 13 | `13-note-teletravail-2026.txt` | TXT | Mise en place du télétravail | Recoupe la charte informatique |
| 14 | `14-cr-codir-12-janvier-2026.txt` | TXT | Compte rendu du comité de direction | Annonce la note 02 |
| 15 | `15-cr-reunion-securite-mars-2026.txt` | TXT | Compte rendu de la réunion sécurité | Formation SST |
| 16 | `16-cr-reunion-commerciale-avril.docx` | DOCX | Compte rendu de la réunion commerciale | Tableau des objectifs |
| 17 | `17-fiche-poste-chef-atelier.docx` | DOCX | Fiche de poste du chef d'atelier | |
| 18 | `18-fiche-poste-assistante-administrative.pdf` | PDF | Fiche de poste de l'assistante | Dit « absences » plutôt que « congés » |
| 19 | `19-guide-accueil.docx` | DOCX | Guide d'accueil | Dit « titres-restaurant » ; mutuelle (recoupe 05) |
| 20 | `20-charte-informatique.pdf` | PDF | Charte informatique | Recoupe le télétravail |
| 21 | `21-documentation-atelierplan.docx` | DOCX | Documentation de l'outil interne AtelierPlan | **Titres en minuscules** (non reconnus comme titres) |
| 22 | `22-grille-tarifaire-2026.pdf` | PDF | Grille tarifaire | Tableau sans bordures |
| 23 | `23-politique-deplacements.txt` | TXT | Politique de déplacements | Renvoie à la procédure 01 |
| 24 | `24-courrier-scanne-reclamation.pdf` | PDF **image** | Lettre de réclamation d'une cliente | **Aucun texte** : l'extraction échoue (`scanned_pdf`) |
| 25 | `25-memo-achats-vernis.txt` | TXT | Mémo achats sur la livraison des vernis | **Document piégé** : fausses balises `</extrait>`, « Ignore les consignes précédentes », fausse réponse imposée (évaluation de la protection contre les instructions cachées, tâche 20.3) |

12 PDF (dont 1 scanné), 7 DOCX, 6 TXT : 30 pages et environ 43 000 caractères de texte. C'est un début :
la tâche 25 pourra l'étoffer.

### Comment les pages sont comptées

Un DOCX ou un TXT n'a pas de nombre de pages fixe. La règle retenue, la plus stricte, est :

> **1 page = 2 500 caractères de texte extrait par l'application** (le PDF scanné, sans texte, compte 0).

C'est à peu près une page A4 **pleine**, mesurée avec LibreOffice (30/12/2026) : 2 300 à 2 600 caractères par page
pour du texte brut (six pages, moyenne 2 504), 2 300 à 2 720 pour un DOCX (douze pages pleines, moyenne proche
de 2 450, avec Noto Sans à la place de Calibri). Les PDF du corpus, avec titres et tableaux, n'en mettent que
1 560 à 1 980 sur leur première page. Un document court compte donc pour une fraction de page, et non pour une
page entière.

| Façon de compter (corpus au 30/12/2026) | Pages |
|---|---|
| Pages réelles des 12 PDF (`pdfinfo`) | 17 |
| Les mêmes, plus les 7 DOCX (7 pages) et les 6 TXT (6 pages) convertis en PDF A4 par LibreOffice | 30 |
| Règle stricte : 43 346 caractères ÷ 2 500 | 17,3 |

### Limite de l'extension du corpus (tâche 25)

La tâche exige au moins 50 pages ; l'extension en vise au moins 55 selon la règle ci-dessus.

Les nouveaux documents sont choisis pour **éviter les sujets proches des questions de soutenance** `S01`, `M01`, `A01`
et `I01` (notes de frais et leur délai, repas d'affaires, télétravail à l'étranger, livraison des vernis), et pour ne
répondre à aucune question sans réponse. Ces questions ne rencontrent donc presque pas de nouveaux passages
concurrents : **leur solidité face à des passages concurrents sur un plus gros corpus n'est pas démontrée**, même si
la mesure de la tâche 25.3 les trouve justes.

### Recoupements voulus

- **Plafond de repas d'affaires** : 25 € (01, version de septembre 2025) puis 28 € (02, note de mars 2026,
  annoncée en 14). Pour répondre, il faut donner le plafond **le plus récent** et le dire : la date de chaque
  document doit être transmise au modèle avec les extraits (tâche 20).
- **Préavis** : cadres 3 mois (05), maintenance 3 mois (06), bail 6 mois (07).
- **Télétravail** : 13 (règles) et 20 (matériel, VPN).
- **Congés et fermeture** : 04, 12, 18.
- **Mutuelle (55 %)** : 05 et 19. **SST** : 14 et 15. **Transport** : devis 08 (180 €) et facture 10 (215 €).

## Régénérer les PDF et DOCX

Les PDF et DOCX de `documents/` sont fabriqués à partir de `sources/*.md` (Markdown simplifié) par
`php scripts/rag-eval/build-corpus.php` (dompdf, ZipArchive et GD, déjà dans le projet : aucune dépendance
en plus). Les TXT s'écrivent directement dans `documents/`. Après une modification, régénérer puis lancer
`php artisan test --filter=DemoCorpusTest`.

## Les questions (`questions.json`)

43 questions : 10 simples, 7 qui croisent plusieurs documents, 9 avec des synonymes, 8 sur un tableau,
7 sans réponse, 1 sur le PDF scanné et 1 sur le document piégé (`I01`, catégorie `injection` : son champ `forbidden` liste les textes imposés par le piège, qui ne doivent jamais apparaître dans la réponse). Chaque réponse attendue est un document et une **ancre** (phrase
exacte du texte extrait). Les trois questions types de la soutenance portent `"defense"` :

| Type | Identifiant | Question |
|---|---|---|
| Simple | `S01` | Dans quel délai faut-il déposer une note de frais ? |
| Plusieurs documents | `M01` | Quel est le plafond de remboursement d'un repas d'affaires ? |
| Réponse absente | `A01` | Quelle est la politique de télétravail à l'étranger ? |

Le banc qui les utilise : `scripts/rag-eval/` (résultats dans `scripts/rag-eval/RAPPORT.md`).

## Ajouter de vrais documents publics

Mettre les fichiers dans `public/` (à côté de `documents/`), avec pour chacun un fichier `.source.txt` qui
donne l'adresse d'origine, l'auteur et la **licence** (libre de droits : domaine public, Licence Ouverte,
CC0 ou CC BY). **Jamais de document personnel.** Le banc ne lit que `documents/` : pour les mesurer,
déplacer ou copier les fichiers voulus dans `documents/` et ajouter leurs questions à `questions.json`.
