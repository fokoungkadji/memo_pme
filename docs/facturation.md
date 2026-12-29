# Facture électronique : analyse et choix du format (tâche 23.1)

Document de décision, rédigé le 29/12/2026. Aucun code applicatif n'est modifié par cette sous-tâche.

## 1. Décision retenue

| Question | Décision |
|---|---|
| Format | **Factur-X, profil EN 16931** : le PDF actuel passé en PDF/A-3, avec le XML CII intégré (`factur-x.xml`) |
| XML seul | Le même fichier CII, rangé dans `invoices.xml_path` et téléchargeable à part |
| Nouvelle dépendance | Aucune |
| Validation dans l'application | XSD CII D16B avec `DOMDocument::schemaValidate`, plus des tests qui vérifient les calculs |
| Validation hors application | Mustang CLI (Schematron EN 16931, Factur-X et PDF/A), en recette seulement |
| Factures déjà émises | Pas de génération rétroactive |
| Arrondis | Le calcul actuel est conservé ; un test interdit un prix qui ne tombe pas juste |

Ces décisions ont été validées le 29/12/2026 : voir la [section 10](#10-décisions-du-29122026). La 23.2 (données de l'acheteur et du vendeur) les applique.

## 2. L'existant

| Élément | Où | Ce qu'il fait |
|---|---|---|
| Émission | `app/Services/InvoiceService.php` | Une facture par achat payé, numéro `MEMO-AAAA-000001` continu par année (table `invoice_sequences`) |
| Copie figée | `app/Support/InvoiceData.php`, colonne `invoices.data` | Vendeur, client, ligne, montants, devise, mode de paiement, période d'abonnement |
| Montants | `app/Support/InvoiceAmounts.php` | Centimes entiers ; HT tiré du TTC, TVA par différence ; taux en points de base |
| Immuabilité | `app/Models/Invoice.php` | Seuls les fichiers, les essais du XML et l'envoi de l'email peuvent changer |
| PDF | `resources/views/pdf/invoice.blade.php`, dompdf 3.1.6 | Disque privé `invoices` |
| Tâches de fond | job `GenerateInvoice`, commande `billing:generate-missing-invoices` | Facture, PDF puis email ; rattrapage toutes les 10 minutes |
| Téléchargements | `credits.invoice`, `admin.purchases.invoice` | Propriétaire seul (404 sinon) ; admin, avec une ligne au journal |
| Configuration | `config/billing.php` | Vendeur fictif, TVA 20 %, prix TTC, mode de paiement |
| Tests | `tests/Feature/Billing/`, `tests/Unit/InvoiceAmountsTest.php` | Émission, numérotation concurrente, PDF, email, droits, migration |

La colonne `invoices.xml_path` existait déjà ; la 23.4 la remplit. Aucun flux de remboursement n'existe : le statut `refunded` est prévu dans `PaymentStatus`, mais aucun code de l'application ne l'écrit.

## 3. Champs d'EN 16931

EN 16931 nomme chaque donnée `BT-n` (champ) ou `BG-n` (groupe). La norme elle-même est payante : la liste ci-dessous vient des règles de validation publiques (`BR-…`) et a été confrontée à un prototype passé au validateur.

Légende : ✅ déjà figée dans la facture · ⚙️ constante ou configuration · ❌ **à ajouter**.

### 3.1 Obligatoires

| Champ | Contenu | Source | Valeur |
|---|---|---|---|
| BT-24 | Identifiant de la spécification | ⚙️ | `urn:cen.eu:en16931:2017` |
| BT-1 | Numéro de facture | ✅ | `number` |
| BT-2 | Date d'émission | ✅ | `issued_at`, jour en `Europe/Paris` |
| BT-3 | Type de document | ⚙️ | `380` (facture) |
| BT-5 | Devise | ✅ | `currency` |
| BT-27 | Nom du vendeur | ✅ | `seller.name` |
| BT-40 | Pays du vendeur | ❌ | `FR` : l'adresse figée est une liste de lignes libres |
| BT-29, 30 ou 31 | Identifiant du vendeur | ✅ | `seller.siren` (BT-30, schéma `0002`), sans espaces |
| BT-31 | N° de TVA du vendeur (requis pour la catégorie S) | ✅ | `seller.vat_number`, sans espaces |
| BT-44 | Nom de l'acheteur | ✅ | `customer.name` |
| **BT-55** | **Pays de l'acheteur** | ❌ | **Aucune donnée aujourd'hui** |
| BT-126 | Identifiant de ligne | ⚙️ | `1` |
| BT-153 | Désignation | ✅ | `line.designation` |
| BT-129, BT-130 | Quantité et unité | ✅ ⚙️ | `quantity`, unité `C62` (« un ») |
| BT-146 | Prix unitaire net | ✅ | `line.unit_price_cents` |
| BT-131 | Montant net de la ligne | ✅ | égal au HT (une seule ligne) |
| BT-106, BT-109 | Somme des lignes, total HT | ✅ | `amounts.subtotal_cents` |
| BT-116, BT-117 | Base et montant de TVA | ✅ | HT et TVA |
| BT-118, BT-119 | Catégorie et taux de TVA | ⚙️ ✅ | `S`, `vat_rate_bp` |
| BT-112, BT-115 | Total TTC, reste à payer | ✅ ⚙️ | TTC ; reste à payer `0.00` |

### 3.2 Présents selon le cas, et utiles ici

| Champ | Contenu | Source | Remarque |
|---|---|---|---|
| BT-110 | Total de TVA | ✅ | |
| BT-113 | Montant déjà payé | ✅ | égal au TTC : la facture est émise après paiement |
| BT-72 | Date de la prestation | ✅ | `sold_at` |
| BT-73, BT-74 | Période facturée | ✅ | abonnements ; absente des plus anciennes factures |
| BT-81 | Code du mode de paiement | ❌ | proposé : `68` (paiement en ligne) |
| BT-82 | Libellé du mode de paiement | ✅ | `payment_method` |
| BT-22 | Note | ❌ | la mention « démonstration » est lue dans la configuration au rendu : la figer |
| BT-35, 37, 38 | Rue, ville, code postal du vendeur | ❌ | à structurer dans la configuration |
| BT-50, 52, 53 | Rue, ville, code postal de l'acheteur | ❌ | non exigés par EN 16931 (seul le pays l'est) |
| BT-47, BT-48 | SIREN et n° de TVA de l'acheteur | ❌ | pour un client professionnel |

### 3.3 Données manquantes, en résumé

1. **Adresse de l'acheteur**, au minimum le pays. C'est le seul manque qui exige une saisie. Le droit français demande aussi l'adresse du client sur une facture (article 242 nonies A de l'annexe II au CGI, non revérifié pour ce document).
2. **Adresse structurée du vendeur** : rue, code postal, ville, code pays.
3. **Constantes** : type de document, catégorie de TVA, unité, code de paiement.
4. **Mention de démonstration** à figer avec la facture.

Le générateur devra aussi retirer les caractères interdits par XML 1.0 (caractères de contrôle) des textes saisis : l'API XML échappe `&` et `<`, mais ne filtre pas ceux-là.

## 4. UBL, CII ou Factur-X

Les trois portent les mêmes données EN 16931.

| Critère | UBL 2.1 | CII D16B | Factur-X (PDF/A-3 + CII) |
|---|---|---|---|
| Difficulté | Moyenne | Moyenne | CII, plus environ 40 lignes pour le PDF |
| XSD sans dépendance | Oui (XSD OASIS) | Oui, **essayé avec PHP** | Oui pour le XML ; le PDF/A se vérifie hors application |
| Intérêt pour l'utilisateur | Fichier illisible sans logiciel | Idem | **Un seul fichier, lisible et exploitable** |
| Raccord avec l'existant | Second fichier à proposer | Idem | Mêmes routes, même email, même disque |
| Faisabilité avec l'existant | Non prototypé | Prototypé | **Prototypé et validé** |

### 4.1 Ce que le prototype a montré

Un script jetable, hors du dépôt et sans base de données, a produit une facture à partir de la vraie vue `pdf.invoice`, avec un XML écrit par `DOMDocument`. Résultat avec Mustang CLI 2.27.0 :

- XML : schéma et règles métier valides ;
- PDF : **conforme PDF/A-3b** (veraPDF, inclus dans Mustang), 32 Ko ;
- Factur-X : valide ;
- contre-épreuve : un XML sans code pays, avec une TVA fausse de 2 € ou avec une TVA incohérente avec son total est refusé.

Points à reprendre dans la 23.4 :

1. **Piège silencieux** : `Pdf::loadView(...)->setOption(['isPdfAEnabled' => true])` est sans effet. L'option arrive après la création du canevas, et le PDF sort sans métadonnées ni profil couleur, sans aucune erreur. Il faut appeler `getDomPDF()->setOptions(...)` avant le rendu. Un test doit vérifier la présence de `pdfaid:part` et de `/AFRelationship` dans le fichier.
2. Le fichier se joint avec `addEmbeddedFile()` de dompdf (type `text/xml`, relation `Alternative` sur le catalogue) et les métadonnées Factur-X avec `setAdditionalXmpRdf()`. Ces méthodes viennent du moteur CPDF, et dompdf qualifie son mode PDF/A d'expérimental : une mise à jour de dompdf doit repasser la validation.
3. Toutes les polices doivent être incorporées : DejaVu Sans l'est, les polices PDF de base (Helvetica) ne sont pas permises.

### 4.2 Recommandation

**Factur-X, profil EN 16931.** C'est le seul choix utile à un utilisateur sans logiciel de facturation, il réutilise le PDF, les routes et l'email, et sa faisabilité est démontrée. Le XML CII reste téléchargeable seul, comme le demande la 23.4.

Versions, d'après le [site de la FNFE-MPE](https://fnfe-mpe.org/factur-x/) consulté le 29/12/2026 : Factur-X 1.10 a été publié le 8 décembre 2026 et doit entrer en vigueur le 4 janvier 2027 ; seuls les profils EN 16931 et EXTENDED sont admis pour les réformes française et allemande.

## 5. Stratégie de validation

### 5.1 Dans l'application et les tests : XSD

- Schémas **CII D16B** de l'UN/CEFACT, rangés dans `resources/xsd/cii-d16b/` avec un `README` (source, date, licence).
- Licence, lue dans l'en-tête des fichiers : « Copyright (C) UN/CEFACT (2016) », copie et distribution permises à condition de garder la mention et de ne pas modifier les fichiers.
- Source de référence : le site de l'UNECE, qui a refusé la consultation automatique (403). Les copies essayées viennent de l'archive Mustang. En 23.3, il faudra télécharger l'archive officielle à la main, ou reprendre ces copies en le notant.
- Les schémas propres à Factur-X ne sont pas rangés dans le dépôt : leur téléchargement passe par un formulaire et le site de la FNFE-MPE n'indique pas de licence.
- `schemaValidate` sur la facture du prototype : `true`.
- **Fait en 23.3** : les copies de l’archive Mustang sont dans `resources/xsd/cii-d16b/`, avec leur provenance et leurs empreintes. Elles n’ont pas été comparées à l’original de l’UNECE.

### 5.2 Hors application : Schematron et PDF/A

PHP n'a pas de processeur XSLT 2. La vérification se fait avec **[Mustang CLI](https://github.com/ZUGFeRD/mustangproject)** 2.27.0 (licence Apache), un seul fichier `.jar` pris sur Maven Central (SHA-1 `c2c880c6dc509062366e8e461684dd8a6b24a14b`), rangé hors du dépôt, jamais une dépendance du projet. Java 21 est déjà installé sur le poste.

```bash
java -jar Mustang-CLI-2.27.0.jar --action validate --source facture.pdf
```

Le critère est `<summary status="valid"/>` (code de sortie 0). Les notices `BR-DE-…` et `PEPPOL-…` sont des règles allemandes et Peppol, sans portée ici. Les règles EN 16931 de référence sont celles du dépôt [ConnectingEurope/eInvoicing-EN16931](https://github.com/ConnectingEurope/eInvoicing-EN16931) (version 1.3.17, licence EUPL 1.2) ; la version embarquée par Mustang n'a pas été vérifiée.

### 5.3 Ce que le validateur ne voit pas

La règle `BR-CO-17` (TVA = base × taux) est écrite dans le Schematron avec une **tolérance de 1 €**. Essai : HT 8,33 €, TVA 1,66 € au lieu de 1,67 €, total 9,99 € : **déclaré valide**.

Un validateur vert ne prouve donc pas que les arrondis sont justes. Les tests de la 23.3 doivent vérifier les égalités au centime près.

## 6. Arrondis

### 6.1 Les deux calculs

| | HT | TVA | Le total retombe sur le TTC |
|---|---|---|---|
| Actuel | TTC / 1,2, arrondi | TTC − HT | Toujours, par construction |
| EN 16931 | somme des lignes | HT × 20 %, arrondi | Pas toujours |

Le prix payé ne doit jamais changer : le TTC du catalogue reste la référence, et `BT-113` (déjà payé) vaut toujours ce TTC.

### 6.2 Les prix actuels : les deux calculs donnent le même résultat

| TTC | HT | TVA actuelle | TVA EN 16931 | Écart |
|---|---|---|---|---|
| 4,90 € (pack 50) | 4,08 € | 0,82 € | 0,82 € | 0 |
| 14,90 € (pack 200) | 12,42 € | 2,48 € | 2,48 € | 0 |
| 29,90 € (pack 500) | 24,92 € | 4,98 € | 4,98 € | 0 |
| 9,90 € (abonnement) | 8,25 € | 1,65 € | 1,65 € | 0 |

**Rien à changer pour le catalogue actuel**, et les factures émises avec ces prix sont déjà conformes.

### 6.3 Quand le total ne retombe pas

À 20 %, un TTC dont le montant en centimes laisse un reste de 3 dans la division par 6 ne peut être obtenu par aucun HT. Sur les montants de 0,01 € à 1 000 €, c'est un prix sur six (16 667 sur 100 000).

| TTC payé | HT | TVA = HT × 20 % | HT + TVA | Écart |
|---|---|---|---|---|
| 9,99 € | 8,33 € | 1,666 → 1,67 € | 10,00 € | +0,01 € |
| 9,99 € | 8,32 € | 1,664 → 1,66 € | 9,98 € | −0,01 € |
| 4,89 € | 4,08 € | 0,816 → 0,82 € | 4,90 € | +0,01 € |

Le même phénomène existe à d'autres taux (10 % : un prix sur onze ; 5,5 % : environ un sur dix-neuf).

### 6.4 Comment concilier

**Option A, recommandée : n'autoriser que des prix qui tombent juste.**

- `InvoiceAmounts` ne change pas, le PDF non plus, les factures émises non plus.
- Un test parcourt le catalogue et vérifie, au taux configuré, que `HT + arrondi(HT × taux) = TTC`. Un prix à 9,99 € ferait échouer la CI : il faudrait choisir 9,98 € ou 10,00 €.
- Le générateur XML refait la vérification et refuse de produire une facture incohérente.

**Option B : accepter tous les prix avec le montant d'arrondi `BT-114`.**

Pour 9,99 € : HT 8,33, TVA 1,67, total TTC 10,00, déjà payé 9,99, arrondi −0,01, reste à payer 0,00. La formule `BR-CO-16` (reste = total − payé + arrondi) est respectée, et le prototype passe le validateur.

Elle coûte plus cher : un champ d'arrondi figé (nul par défaut), une ligne « Arrondi » sur le PDF, et `InvoiceAmounts::fromStored`, qui exige aujourd'hui `HT + TVA = TTC`, à assouplir. La facture affiche alors un total TTC différent du prix annoncé, ce qui se justifie mal pour une vente à prix TTC.

**Dans les deux cas, les factures émises restent identiques** : leurs montants sont relus tels quels (`fromStored`), jamais recalculés, et leur PDF est déjà sur le disque.

## 7. Vendeur fictif

### 7.1 Vérification des identifiants, le 29/12/2026

| Identifiant | Annuaire des entreprises ([API publique](https://recherche-entreprises.api.gouv.fr/docs/)) | [VIES](https://ec.europa.eu/taxation_customs/vies/) | Conclusion |
|---|---|---|---|
| SIREN `000 000 000` | 0 résultat | sans objet | Ne correspond à aucune entreprise |
| TVA `FR00 000000000` | sans objet | non valide | Ne peut pas exister : la clé d'un SIREN nul serait `12`, pas `00` |
| TVA `FR12 000000000` (clé juste) | sans objet | non valide | Non attribué non plus |

**Les valeurs actuelles sont conservées.** L'adresse (`12 rue de l’Exemple`) est manifestement fictive et le domaine `example.test` est réservé aux essais.

### 7.2 Nom du vendeur

`Mémo_PME` seul ne dit pas qu'il s'agit d'une démonstration, et un fichier XML circule sans la mise en page du PDF. Proposition :

> **Mémo_PME Démonstration (société fictive)**

La mention « Document de démonstration, paiement simulé, sans valeur comptable » irait aussi dans la note `BT-22` du XML. Le changement ne concerne que les factures à venir ; les anciennes gardent leur copie figée. Il ne demande aucune variable dans le `.env`. L'existence d'une entreprise réelle appelée « Mémo PME » n'a pas été recherchée.

## 8. Factures déjà émises et avoirs

### 8.1 Pas de génération rétroactive

La copie figée d'une ancienne facture n'a ni pays de l'acheteur ni adresse structurée du vendeur. Produire son XML obligerait à inventer ces données ou à les lire dans le compte d'aujourd'hui, ce qui contredit « une facture émise ne change jamais ». Certaines n'ont d'ailleurs plus de compte.

Règle proposée : un XML est produit seulement si la facture figée contient toutes les données obligatoires. Sinon, le PDF actuel reste le seul document, sans bouton XML. Un PDF ancien reconstruit (fichier perdu) reste un PDF simple.

Si une génération rétroactive était tout de même voulue, elle passerait d'abord par un mode à blanc montré avant toute écriture.

### 8.2 Avoirs

Aucun remboursement n'existe dans l'application : rien n'est à développer. Le principe, le jour venu : un nouveau document de type `381`, avec son propre numéro, qui cite la facture d'origine (`BT-25`, `BT-26`). La facture d'origine n'est ni modifiée ni supprimée.

### 8.3 Erreur de génération

Le XML et le PDF sont produits ensemble, par le job `GenerateInvoice`, après le paiement. Une erreur ne bloque jamais l'achat : elle est journalisée et rejouée par `billing:generate-missing-invoices`. Un PDF sans son XML n'est pas envoyé pour une facture éligible, afin de ne pas avoir à modifier un document déjà reçu.

Précision du 29/12/2026 (23.3), à appliquer en 23.4 : si le générateur refuse une facture parce qu’un montant ne tombe pas juste, l’achat n’est jamais bloqué. La facture PDF est produite et envoyée quand même, l’erreur est signalée et la génération du XML reste rejouable. Cette règle l’emporte sur la dernière phrase du paragraphe précédent. Un XML produit après l’envoi du PDF ne devra pas modifier ce PDF. Le test de `BillingConfigTest` empêche d’ajouter au catalogue un prix dans ce cas.

### 8.4 Renouvellement sans adresse : pas de XML

Un renouvellement d’un abonné sans adresse de facturation n’a **pas de XML** : sa facture est un PDF simple. Aucun pays n’est supposé. Dès que l’adresse est saisie, les renouvellements **suivants** en ont un, car chacun fige l’adresse du jour. Les factures déjà émises ne changent pas.

### 8.5 Fin de la période d’abonnement : la veille

Décidé le 29/12/2026, fait en 23.4. EN 16931 lit BT-74 comme le dernier jour inclus : la facture d’un abonnement du 29/12 au 29/01 indique « du 29/12 au 28/01 », dans le XML et dans le PDF, et la suivante commence le 29/01. Un abonnement du 31/01 au 28/02 indique « du 31/01 au 27/02 ».

- La veille ne concerne que la période écrite sur la facture. L’abonnement, lui, dure un mois compté sur la date de Paris (`App\Support\SubscriptionPeriod`, recette 23.5) : un paiement le 01/03 à 0 h 30 donne l’accès jusqu’au 01/04 à 0 h 30, et non jusqu’au 29/03 comme avec un calcul en UTC.
- Un réabonnement commence au paiement, même si l’ancien abonnement a fini dans le mois. Avant, la facture affichait l’ancienne fin comme début ; l’accès, lui, était déjà d’un mois complet.
- Les factures déjà émises gardent leur période. La facture `MEMO-2026-000003` indique donc encore le 24/01/2027, jour où commencera le renouvellement suivant.

## 9. La réforme française

Sources officielles consultées le 29/12/2026 :

- [calendrier de la réforme](https://www.impots.gouv.fr/sites/default/files/media/1_metier/2_professionnel/EV/2_gestion/290_facturation_electronique/calendrier_reforme_facturation_electronique_18012024.pdf.pdf) (impots.gouv.fr, fichier de janvier 2024) : depuis le 01/09/2026, toutes les entreprises doivent pouvoir **recevoir** des factures électroniques, et les grandes entreprises et ETI doivent en **émettre** ; les TPE et PME émettront à partir du **01/09/2027**, avec le même calendrier pour l'e-reporting ;
- [page de la réforme](https://www.impots.gouv.fr/professionnel/je-passe-la-facturation-electronique) (modifiée le 01/09/2026) : les factures passent par une **plateforme agréée** ;
- [données d'e-reporting](https://www.impots.gouv.fr/e-reporting-donnees-de-transaction) (mise à jour d'août 2026) : les ventes à une **personne non assujettie** (un particulier) relèvent de l'e-reporting, avec le HT et la TVA **agrégés par jour**.

**Ce que fait Mémo_PME, et ce qu'elle ne fait pas.** La tâche produit un fichier au format Factur-X EN 16931. Elle ne transmet rien à une plateforme agréée, ne fait pas d'e-reporting et n'applique pas les règles françaises complémentaires (`BR-FR`, publiées par la [FNFE-MPE](https://github.com/fnfempe/France_RFE)). Le fichier ne rend donc pas, à lui seul, un vendeur conforme à la réforme.

## 10. Décisions du 29/12/2026

Les sections précédentes gardent l'analyse telle qu'elle a été rédigée ; là où elles disent « proposition », la décision ci-dessous fait foi.

| n° | Question | Décision |
|---|---|---|
| 1 | Factur-X EN 16931 ? | Oui |
| 2 | Comment saisir l'adresse de l'acheteur ? | Adresse de facturation au profil (adresse, code postal, ville, pays), exigée avant un achat ; les renouvellements d'abonnement la réutilisent |
| 3 | Clients professionnels : raison sociale, SIREN, n° de TVA ? | Champs facultatifs |
| 4 | Abonnés actuels sans adresse ? | Le renouvellement continue ; facture PDF simple tant que l'adresse manque |
| 5 | Arrondis : option A ou B ? | A |
| 6 | Nouveau nom du vendeur ? | « Mémo_PME Démonstration (société fictive) » |
| 7 | Génération rétroactive ? | Non |

Précisions décidées avant la 23.2 :

| n° | Question | Décision |
|---|---|---|
| 8 | Quels pays pour l'acheteur ? | France seule (`FR`), dans une liste extensible (`billing.countries`) : la TVA appliquée est la TVA française |
| 9 | Client professionnel : quel nom d'acheteur ? | La raison sociale (`BT-44`) ; le nom de la personne en dessous, comme contact |
| 10 | Que vérifier sur le SIREN et le n° de TVA ? | Format et clé de contrôle, sans service externe ; la clé de TVA vaut (12 + 3 × (SIREN mod 97)) mod 97 et le numéro doit reprendre le SIREN saisi. Les clés à lettres ne sont pas reconnues |
| 11 | Quand tester les arrondis ? | Dès la 23.2 (`BillingConfigTest`) |

Le vendeur garde les identifiants de démonstration de la section 7 (`FR00 000000000` ne respecte pas la formule, à dessein : ce numéro ne peut pas exister). La vérification ne porte que sur la saisie de l'acheteur. Le 29/12/2026, l'annuaire des entreprises ne donnait aucun résultat pour « Mémo PME » et « Memo PME Demonstration », et la base adresse nationale aucun pour l'adresse de démonstration.

## 11. Limites de cette analyse

- La norme EN 16931 (payante) n'a pas été lue : les champs viennent des règles de validation publiques et du prototype.
- La spécification Factur-X 1.10 (derrière un formulaire) n'a pas été lue : les métadonnées XMP du prototype suivent la structure connue du format et sont acceptées par le validateur.
- Le prototype n'a essayé que l'abonnement à 9,90 € et le cas d'arrondi à 9,99 €, sans période d'abonnement ; UBL n'a pas été prototypé.
- Le PDF/A n'a été vérifié qu'avec le veraPDF embarqué dans Mustang.

## 12. Mise en œuvre et validation (23.4)

### 12.1 Fonctionnement

1. Le job `GenerateInvoice`, lancé après le paiement ou le renouvellement, écrit le XML (`CiiInvoiceWriter`), puis le PDF Factur-X qui le contient (`InvoicePdfRenderer::facturX`).
2. Si le générateur refuse ou si une erreur survient, le PDF simple est produit et envoyé.

| Cas | PDF | XML | Nouvel essai |
|---|---|---|---|
| Facture complète | Factur-X | oui | sans objet |
| Donnée manquante (abonné sans adresse) | simple | non | non : la copie figée ne changera pas |
| Montant refusé ou erreur technique | simple | rejoué | oui, par `billing:generate-missing-invoices`, 5 essais au plus |
| Seul le PDF/A échoue | simple | oui | non : le PDF déjà remis ne change pas |
| Facture émise avant la 23.4 | inchangé | non | jamais (`xml_failed_at` vide) |

- Un PDF perdu est refait depuis la copie figée, avec son XML (refait lui aussi s’il a disparu). Si le Factur-X échoue alors, un PDF simple le remplace et l’erreur est journalisée. La commande `billing:generate-missing-invoices` repère les fichiers disparus et les refait aux mêmes chemins, sans second email, même si le compte a été supprimé.
- Un mot très long (nom, rue, email sans espace) passe à la ligne dans les colonnes Vendeur et Client.
- Quand la génération échoue, le journal et `failed_jobs` ne reçoivent que l’identifiant de la facture, la classe de l’erreur et son code, jamais le message.
- Un essai qui échoue ne laisse aucun fichier sur le disque.
- Un caractère que DejaVu Sans ne dessine pas (idéogramme, thaï, hindi, ⭐) devient « ? » dans le PDF : dompdf prendrait sinon une police non intégrable, que PDF/A refuse. Le XML garde le vrai nom.

### 12.2 Ce que dompdf 3.1.6 sait faire

Lu dans son code, sans le modifier : polices intégrées (une police non intégrable lève une erreur), profil sRGB, métadonnées supplémentaires (`setAdditionalXmpRdf`), fichier joint avec `/AFRelationship` (`addEmbeddedFile`). Son mode PDF/A reste « expérimental ».

**Après toute mise à jour de dompdf ou de la vue `pdf.invoice`, repasser les deux validateurs.** Les tests vérifient les marqueurs du fichier, pas sa conformité.

### 12.3 Validation du 29/12/2026, hors application

- [veraPDF](https://software.verapdf.org/rel/verapdf-installer.zip) 1.30.4, archive SHA-256 `04415ef3f149526a3048b9889723e81320ddf013bd891bcc7f0f297f3eadcc23` (calculée au téléchargement ; aucune empreinte officielle trouvée à côté de l’archive) : `verapdf -f 3b --format text facture.pdf` ;
- Mustang CLI 2.27.0 (voir § 5.2) : `java -jar Mustang-CLI-2.27.0.jar --action validate --source facture.pdf`.

| PDF produit par l’application | veraPDF (PDF/A-3b) | Mustang (Factur-X, EN 16931) |
|---|---|---|
| Particulier, pack | conforme | valide |
| Professionnel, abonnement avec période | conforme | valide |
| Nom avec `&`, `<`, `]]>`, emoji, lettres accentuées | conforme | valide |
| Nom en chinois, thaï et hindi, avec ⭐ | conforme | valide |
| Montant de 9,98 € | conforme | valide |
| Nom très long | conforme | valide |
| Témoin : PDF simple | refusé | refusé |
