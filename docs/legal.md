# Pages légales : sources et vérifications

Registre des sources des pages `/mentions-legales`, `/conditions-generales-de-vente`, `/confidentialite` et `/cookies` (tâche 14.2). Projet de démonstration : ce document n'est pas un avis juridique.

**Règle :** une obligation écrite sur une page doit figurer ici avec sa source officielle et sa date de consultation. Toute modification d'une page met à jour `legal.updated_on` (`config/legal.php`).

## 1. Sources consultées le 30/12/2026

| Sujet | Source officielle | « Vérifié le » affiché | Utilisé pour |
|---|---|---|---|
| Mentions d'un site | [service-public F37351](https://entreprendre.service-public.gouv.fr/vosdroits/F37351) | 13/10/2026 | hébergeur (nom, adresse, téléphone), directeur de la publication, droit de limitation. La fiche vise les sites d'entreprises et cite l'article 1-1 de la loi 2004-575 (LCEN). |
| Cookies | [service-public F31228](https://entreprendre.service-public.gouv.fr/vosdroits/F31228) | 13/10/2026 | exemption de consentement des traceurs strictement nécessaires (authentification, choix de langue, panier) ; pas de bandeau |
| CGV entre professionnels | [service-public F33527](https://entreprendre.service-public.gouv.fr/vosdroits/F33527) | 01/07/2026 | CGV non obligatoires entre professionnels ; si elles existent : prix, conditions de règlement, pénalités (au moins 3 fois le taux d'intérêt légal), indemnité de 40 € (code de commerce L441-1 et D441-5) |
| Médiation | [service-public F33338](https://entreprendre.service-public.gouv.fr/vosdroits/F33338) | 16/10/2026 | obligatoire envers les consommateurs, pas entre professionnels (code de la consommation L612-1) |
| Vente en ligne | [service-public F23455](https://entreprendre.service-public.gouv.fr/vosdroits/F23455) | 19/06/2026 | rétractation de 14 jours du consommateur (L221-18) |
| Information RGPD | [service-public F24270](https://entreprendre.service-public.gouv.fr/vosdroits/F24270) | 26/04/2024 | informations à donner, droits, réponse sous un mois, réclamation à la CNIL |
| Conservation des pièces | [service-public F10029](https://entreprendre.service-public.gouv.fr/vosdroits/F10029) | 01/07/2024 | factures : 10 ans à partir de la clôture de l'exercice (code de commerce L123-22) |
| Coordonnées de l'hébergeur | [epita.fr, mentions légales](https://www.epita.fr/mentions-legales/) | pas de date affichée | SA EPITA, 14/16 rue Voltaire, 94270 Le Kremlin-Bicêtre, 01 44 08 01 01 |

Légifrance, la CNIL et economie.gouv.fr refusent la lecture automatique (erreur 403) : aucune de leurs pages n'a été lue par l'outil.

## 2. Texte fourni par le responsable du projet

Légifrance refusant la lecture automatique, le contenu ci-dessous a été fourni par le responsable du projet le 30/12/2026 ; l'outil ne l'a pas lu lui-même.

- **LCEN, article 1-1, II** (loi SREN n° 2024-449 du 21 mai 2024, [Journal officiel, JORFARTI000049563632](https://www.legifrance.gouv.fr/jorf/article_jo/JORFARTI000049563632)) : les personnes éditant à titre non professionnel peuvent, pour préserver leur anonymat, ne tenir à la disposition du public que le nom, la dénomination ou la raison sociale et l'adresse de l'hébergeur. L'éditeur publie en plus son nom, ce qui va au-delà de ce minimum ; il ne publie ni domicile ni téléphone.

## 3. Choix et interprétations du projet

Ces points ne sont pas affirmés par une source : ce sont nos choix.

- **Statut non professionnel** : un site de démonstration, sans vente réelle, édité par un étudiant. Il affiche pourtant des prix.
- **Cookie `theme`** (interprétation) : préférence d'affichage, assimilée au choix de langue cité comme exempté par la fiche F31228, qui ne nomme pas le thème. Même raisonnement pour `sidebar`.
- **Bases légales RGPD** : contrat (compte, documents, assistant, achats), obligation légale (factures), intérêt légitime (journal, limites, coût).
- **CGV réservées aux professionnels.** L'extension de certains droits à de très petites entreprises (L221-3) n'est pas traitée : texte non lu.
- **Aucun médiateur nommé** : aucun n'est désigné.
- **Exceptions à la rétractation** : la page dit seulement « des exceptions prévues par la loi » (code de la consommation, article L221-28, non lu). L'exception du contenu numérique n'est pas détaillée : les CGV visent les professionnels, et qualifier des crédits de requêtes de « contenu numérique » ou de « service » est une question juridique que le projet ne tranche pas.
- **Contact** : l'adresse email dédiée au projet (`legal.contact_email`), sans adresse postale de contact.

## 4. Vérifications dans l'application (30/12/2026)

- **Cookies relevés dans Chrome** (visite, choix du thème, connexion avec « Rester connecté », barre repliée, paiement) : `memo-pme-session` (`HttpOnly`, 2 h), `XSRF-TOKEN` (2 h), `remember_web_…` (30 jours), `theme` et `sidebar` (1 an). Aucun stockage local, de session, IndexedDB, cache ni service worker. Le journal de navigateur de Laravel Boost ne tourne qu'en développement et ne crée pas de cookie.
- **Journaux de production** (lecture seule sur la VM) : `LOG_STACK=daily`, `LOG_DAILY_DAYS=14` ; `logrotate` d'Apache : quotidien, 14 fichiers. La seconde valeur est reportée dans `legal.web_server_log_days` : la changer si le serveur change.
- **Emails** : `smtp-relay.brevo.com`. Le suivi des clics de Brevo a réécrit des liens (`docs/deploy.md`, dépannage) ; la page dit que Brevo « peut » le faire.

## 5. Limites connues

- Une demande de réinitialisation faite pour un compte jamais supprimé reste en base après son expiration (60 minutes) : aucune purge planifiée.
- Le suivi de l'IA (sans texte) et les achats n'ont pas de durée de conservation.
- Aucune purge des factures de plus de 10 ans, aucun export automatique des données.
- Les transferts de données hors de l'Union européenne par Brevo n'ont pas été vérifiés.

- 30/12/2026 (tâche 14.3) : la page « Crédits et achats » s’appelle « Requêtes et achats » ; les conditions de vente reprennent ce nom.
