format: docx
title: Documentation technique d'AtelierPlan
date: 2026-01-20

# Documentation technique d'AtelierPlan

Document fictif de démonstration. Ébénisterie Marnavelle (fictive). AtelierPlan est l'outil interne (fictif) de planification des commandes de l'atelier. Version 2.4, documentation du 20 janvier 2026. Responsable : Gautier Brenneval.

## présentation

AtelierPlan permet de suivre les commandes, de planifier les machines et d'imprimer les fiches de fabrication. Il fonctionne dans un navigateur, sur le réseau interne uniquement.

## installation du poste

1. Brancher le portable fourni sur le réseau de l'entreprise ou activer le VPN.
2. Ouvrir l'adresse interne d'AtelierPlan dans le navigateur, sur le port 8443.
3. Accepter le certificat de l'entreprise, déjà installé sur les portables.

## connexion

La connexion utilise l'adresse email professionnelle et le mot de passe, plus un code à six chiffres de la double authentification. Après 5 échecs, le compte est bloqué pendant 15 minutes. Pour réinitialiser un mot de passe, écrire au support informatique : l'utilisateur ne peut pas le faire seul.

## rôles et droits

| Rôle | Peut consulter | Peut modifier les commandes | Peut gérer les utilisateurs |
|---|---|---|---|
| Lecture | Oui | Non | Non |
| Planificateur | Oui | Oui | Non |
| Administrateur | Oui | Oui | Oui |

Le chef d'atelier et l'assistante administrative sont planificateurs. Seul le responsable informatique est administrateur.

## créer une commande

1. Choisir « Nouvelle commande » dans le menu.
2. Saisir le client, la référence du devis et la date de livraison souhaitée.
3. Ajouter les pièces à fabriquer, avec leur matière et leurs dimensions.
4. Affecter chaque étape à une machine : scie, CNC ou montage.
5. Enregistrer. Une fiche de fabrication PDF est générée automatiquement.

## sauvegarde et restauration

La base d'AtelierPlan est sauvegardée chaque nuit à 2 h 00 avec le reste du serveur. Pour restaurer une version précédente, il faut demander au responsable informatique, qui garde les sauvegardes 30 jours. La restauration prend environ 20 minutes et l'outil est indisponible pendant ce temps.

## exportation

La liste des commandes s'exporte au format CSV depuis l'écran « Commandes ». Le fichier contient les colonnes : numéro, client, date de livraison, statut et montant HT.

## dépannage

- Page qui ne s'ouvre pas : vérifier le VPN, puis redémarrer le navigateur.
- Erreur « certificat non reconnu » : prévenir le support, ne jamais continuer malgré l'alerte.
- Fiche de fabrication vide : vérifier que chaque pièce a une matière renseignée.
