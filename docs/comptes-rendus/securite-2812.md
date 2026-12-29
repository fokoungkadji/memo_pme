# Mise à jour de sécurité du 28/12/2026

## Avis traités

`composer audit` signalait 8 avis sur 5 paquets, dont un critique.

| Paquet | Avis | Gravité |
|---|---|---|
| livewire/livewire | exécution de code à distance par les composants paginés (`>=4.3.2,<4.4.14`) | critique |
| egulias/email-validator | 2 avis | haute |
| masterminds/html5 | 3 avis | moyenne |
| league/commonmark | `<2.12.0` | moyenne |
| nette/utils | 1 avis | faible |

La production tournait sur Livewire v4.4.13 : elle était touchée.

## Versions

| Paquet | Avant | Après |
|---|---|---|
| livewire/livewire | v4.4.13 | v4.4.14 |
| egulias/email-validator | 4.0.5 | 4.0.7 |
| league/commonmark | 2.11.1 | 2.12.1 |
| masterminds/html5 | 2.13.0 | 2.15.1 |
| nette/utils | v4.1.6 | v4.1.7 |

Commande : `composer update livewire/livewire egulias/email-validator masterminds/html5 league/commonmark nette/utils`.
Aucun autre paquet n'a bougé (ancien et nouveau `composer.lock` comparés) ; `composer.json` est inchangé.

## Vérifications

- `composer audit` : aucun avis. `npm audit --omit=dev` : 0 vulnérabilité.
- Pint, PHPStan (0 erreur), suite complète au format CI : 2 917 tests réussis, aucun avertissement.
- Chrome en local (Ollama réel, Livewire 4.4.14), console sans erreur de CSP (seul message : l'avertissement connu « Deprecated feature » de `livewire.min.js`) :
  - dépôt d'un document TXT : ajouté, extrait, indexé, « Prêt pour l'assistant » ;
  - chat : réponse en direct (« 25 euros par personne [1] … 30 jours »), source citée, arrêt par Échap (« Réponse arrêtée. ») ;
  - liste des conversations : « Afficher plus » (20 → 25) ;
  - « Longue conversation » : messages précédents (40 → 80) ;
  - administration : liste des utilisateurs paginée, page 2 (20 lignes).
- Non testé : 375 px, thème sombre (aucun changement d'affichage dans cette mise à jour).
- Comptes de test locaux et fichiers supprimés, serveur arrêté.
