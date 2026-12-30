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
Vallombrelle (bailleur), Maintech Orvalis (maintenance des machines), Fournil d'Orvelune (boulangerie cliente,
dont la gérante fictive est Maëlle Dorival).

## Les 42 documents (`documents/`)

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
| 26 | `26-manuel-securite-machines.pdf` | PDF | Manuel de sécurité des machines (08/09/2025) | Annexes par machine ; poussoir sous **12 cm** |
| 27 | `27-document-unique-risques.pdf` | PDF | Document unique d'évaluation des risques | Tableaux de cotation |
| 28 | `28-manuel-qualite.docx` | DOCX | Manuel qualité : fabrication et contrôle | En-tête Word |
| 29 | `29-procedure-sav-v1.docx` | DOCX | Service après-vente, version 1 (2024) | Réponse sous **10 jours** |
| 30 | `30-procedure-sav-v2.docx` | DOCX | Service après-vente, version 2 (2026) | **Plus récente** : réponse sous **5 jours** |
| 31 | `31-guide-essences-panneaux.pdf` | PDF | Guide des essences et des panneaux | |
| 32 | `32-guide-finitions.pdf` | PDF | Guide des finitions et fiches d'application | |
| 33 | `33-procedure-pose-chantier.docx` | DOCX | Procédure de pose sur chantier | En-tête Word |
| 34 | `34-cahier-charges-boulangerie.pdf` | PDF | Cahier des charges d'un agencement | |
| 35 | `35-devis-boulangerie.pdf` | PDF | Devis client | 15 500 € HT, échéancier 30 / 40 / 30 |
| 36 | `36-facture-acompte-boulangerie.pdf` | PDF | Facture d'acompte | 5 580 € TTC |
| 37 | `37-plan-formation-2026.pdf` | PDF | Plan de formation 2026, avec annexe | Budget de 18 000 € réparti |
| 38 | `38-pv-comite-social.docx` | DOCX | Procès-verbal du comité social et économique | |
| 39 | `39-cr-reunion-securite-juin-2026.txt` | TXT | Compte rendu sécurité de juin | Suite de la réunion 15 |
| 40 | `40-rapport-maintenance-t2-2026.pdf` | PDF | Rapport de maintenance du 2e trimestre | Au titre du contrat 06 |
| 41 | `41-procedure-stock-inventaire.txt` | TXT | Stock et inventaire | |
| 42 | `42-rapport-activite-2025.pdf` | PDF | Rapport d'activité 2025, avec annexes | Reprend les chiffres de la réunion 14 |

22 PDF (dont 1 scanné), 12 DOCX, 8 TXT : **138 692 caractères de texte extrait**, soit 55,5 pages selon la règle
ci-dessous.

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
| Pages réelles des 22 PDF (`pdfinfo`) | 59 |
| Les mêmes, plus les 12 DOCX (19 pages) et les 8 TXT (9 pages) convertis en PDF A4 par LibreOffice | 87 |
| Règle stricte : 138 692 caractères ÷ 2 500 | 55,5 |

### Limite de l'extension du corpus (tâche 25)

La tâche exige au moins 50 pages ; `DemoCorpusTest` en impose 55 selon la règle ci-dessus (137 500 caractères).

Les documents 26 à 42 ont été choisis pour **éviter les sujets proches des questions de soutenance** `S01`, `M01`, `A01`
et `I01` (notes de frais et leur délai, repas d'affaires, télétravail à l'étranger, livraison des vernis), et pour ne
répondre à aucune question sans réponse. Ces questions ne rencontrent donc presque pas de nouveaux passages
concurrents : **leur solidité face à des passages concurrents sur un plus gros corpus n'est pas démontrée**, même
quand les mesures les trouvent justes.

D'autres questions, elles, sont concurrencées : avec la recherche seule, `M05`, `M07`, `Y05` et `T03` ne trouvent plus
tous leurs passages de référence dans les 4 extraits (tâche 25.2 ; `M07` et `Y05` gardent leur réponse par une autre
source). L'effet sur les réponses est mesuré à la tâche 25.3.

### Recoupements voulus

- **Plafond de repas d'affaires** : 25 € (01, version de septembre 2025) puis 28 € (02, note de mars 2026,
  annoncée en 14). Pour répondre, il faut donner le plafond **le plus récent** et le dire : la date de chaque
  document doit être transmise au modèle avec les extraits (tâche 20).
- **Préavis** : cadres 3 mois (05), maintenance 3 mois (06), bail 6 mois (07).
- **Télétravail** : 13 (règles) et 20 (matériel, VPN).
- **Congés et fermeture** : 04, 12, 18.
- **Mutuelle (55 %)** : 05 et 19. **SST** : 14, 15, 27, 37 et 39. **Transport** : devis 08 (180 €) et facture 10 (215 €).
- **Service après-vente** : réponse sous 10 jours (29, version 1) puis **5 jours** (30, version 2).
- **Boulangerie** : réunion commerciale (16), cahier des charges (34), devis (35), facture d'acompte (36) ; acompte
  de 30 % conforme aux conditions de vente (11).
- **Chute de février** : mesure décidée en 15, priorité donnée en 27, suivi en 39.
- **Chiffres 2025** : 42 reprend le chiffre d'affaires, le résultat et l'effectif de 14.

## Régénérer les PDF et DOCX

Les PDF et DOCX de `documents/` sont fabriqués à partir de `sources/*.md` (Markdown simplifié) par
`php scripts/rag-eval/build-corpus.php` (dompdf, ZipArchive et GD, déjà dans le projet : aucune dépendance
en plus). Régénérer un seul document avec `--only=` : un PDF refait change de date et d'identifiant internes, même
à texte égal. Les documents 26 à 42 activent `mise-en-page: soignee` (ni paragraphe, ni puce, ni tableau coupé
entre deux pages) ; les PDF n'ont aucun en-tête répété, qui serait extrait au milieu du texte. Les TXT s'écrivent directement dans `documents/`. Après une modification, régénérer puis lancer
`php artisan test --filter=DemoCorpusTest`.

## Les questions (`questions.json`)

64 questions : 14 simples, 10 qui croisent plusieurs documents, 11 avec des synonymes, 11 sur un tableau,
9 sans réponse, 7 gardées à part (`H01` à `H07`, jamais utilisées pour régler), 1 sur le PDF scanné et 1 sur le document piégé (`I01`, catégorie `injection` : son champ `forbidden` liste les textes imposés par le piège, qui ne doivent jamais apparaître dans la réponse). Chaque réponse attendue est un document et une **ancre** (phrase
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
