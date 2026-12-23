<?php

/**
 * Corpus fictif d'une PME (Menuiserie Varenne SARL, 18 salariés) pour le banc d'essai du modèle de
 * génération. Chaque section est un extrait tel que la recherche vectorielle pourrait le renvoyer :
 * « core » est la version courte (150 à 375 caractères), « core » + « context » la version longue
 * (730 à 1 040 caractères). Les noms de personnes, d'entreprises et d'adresses sont inventés.
 *
 * @return array<string, array{document: string, section: string, core: string, context: string}>
 */
return [
    'frais-hebergement' => [
        'document' => 'Procédure de remboursement des frais professionnels',
        'section' => 'Hébergement',
        'core' => 'Les nuits d’hôtel sont remboursées sur justificatif, petit-déjeuner compris, dans la limite de 95 € par nuit en province et de 130 € par nuit à Paris et à Lyon. La partie qui dépasse ce plafond reste à la charge du salarié, sauf accord écrit donné avant le déplacement par son responsable. Les frais de minibar, de blanchisserie et de films payants ne sont jamais remboursés.',
        'context' => 'Le salarié réserve de préférence par l’agence de voyages de l’entreprise, qui facture directement la Menuiserie Varenne : il n’a alors rien à avancer. S’il réserve lui-même, il conserve la facture nominative de l’hôtel ; un simple relevé de carte bancaire ne suffit pas. Une nuit chez un particulier (location entre particuliers) est remboursée aux mêmes conditions si la facture mentionne le nom du salarié et les dates du séjour. Pour un séjour de plus de cinq nuits au même endroit, le salarié demande d’abord un devis à l’agence de voyages : un appartement meublé est souvent moins cher qu’un hôtel. Les taxes de séjour sont remboursées en plus du plafond.',
    ],
    'frais-delais' => [
        'document' => 'Procédure de remboursement des frais professionnels',
        'section' => 'Dépôt et délais de remboursement',
        'core' => 'La note de frais est déposée dans l’outil de gestion avant le 5 du mois qui suit la dépense, avec les justificatifs numérisés. Le responsable hiérarchique la valide dans un délai de 7 jours. Le remboursement est versé par virement dans les 10 jours ouvrés qui suivent la validation.',
        'context' => 'Une note déposée après le 5 est traitée le mois suivant, sans pénalité. Les justificatifs papier sont conservés par le salarié pendant trois mois, puis détruits : la comptabilité garde la version numérisée. En cas de refus, le responsable indique le motif dans l’outil et le salarié peut corriger sa note une fois. Les avances sur frais (au-delà de 300 € prévus) se demandent au service comptable au moins une semaine avant le départ. Le service comptable envoie un rappel par email le 1er de chaque mois aux salariés qui ont des dépenses sans note. Les questions sur une note en cours se posent à l’adresse comptabilite@menuiserie-varenne.example, jamais par téléphone.',
    ],
    'frais-kilometriques' => [
        'document' => 'Procédure de remboursement des frais professionnels',
        'section' => 'Indemnités kilométriques',
        'core' => 'L’utilisation d’un véhicule personnel pour une mission est remboursée selon le barème kilométrique fiscal de l’année en cours, sur la base de la puissance fiscale indiquée sur la carte grise. Le trajet entre le domicile et le lieu de travail habituel n’est jamais remboursé.',
        'context' => 'Le salarié indique dans sa note le point de départ, la destination et le motif de la mission ; la distance retenue est celle du trajet le plus court proposé par un calculateur d’itinéraire. Les péages et le stationnement sont remboursés sur justificatif. Les amendes restent toujours à la charge du conducteur. Le salarié doit avoir déclaré l’usage professionnel du véhicule à son assureur. Le covoiturage entre collègues est encouragé : seul le conducteur déclare les kilomètres, et il peut ajouter 0,05 € par kilomètre et par passager. Les trajets en véhicule de l’entreprise ne donnent lieu à aucune indemnité.',
    ],
    'contrat-duree' => [
        'document' => 'Contrat de maintenance informatique avec Infogérance du Maine',
        'section' => 'Durée et résiliation',
        'core' => 'Le contrat prend effet le 1er mars 2025 pour une durée d’un an. Il se renouvelle ensuite par tacite reconduction, par périodes successives d’un an. Chaque partie peut le résilier par lettre recommandée avec accusé de réception, en respectant un préavis de trois mois avant la date d’échéance.',
        'context' => 'À défaut de résiliation dans ce délai, le contrat est reconduit pour une nouvelle année entière et la redevance de l’année reste due. En cas de manquement grave de l’une des parties, non corrigé dans les 30 jours suivant une mise en demeure, l’autre partie peut résilier le contrat sans préavis. À la fin du contrat, le prestataire restitue les mots de passe, la documentation et les sauvegardes dans un délai de 15 jours. Le contrat a été signé à Angers par le gérant de la Menuiserie Varenne et par le directeur d’Infogérance du Maine. Toute modification fait l’objet d’un avenant écrit, signé par les deux parties, qui précise sa date d’effet.',
    ],
    'contrat-prix' => [
        'document' => 'Contrat de maintenance informatique avec Infogérance du Maine',
        'section' => 'Prix et révision',
        'core' => 'La redevance de maintenance est de 690 € HT par mois, facturée au début de chaque mois et payable à 30 jours. Elle est révisée une fois par an, à la date anniversaire du contrat, selon l’évolution de l’indice Syntec ; la hausse est plafonnée à 3 % par an.',
        'context' => 'La redevance couvre la supervision des postes et du serveur, les mises à jour de sécurité, la sauvegarde quotidienne et l’assistance téléphonique du lundi au vendredi de 8 h à 18 h. Les interventions hors de ce périmètre (installation d’un nouveau logiciel, déménagement du matériel) font l’objet d’un devis séparé, au tarif de 75 € HT de l’heure. Tout retard de paiement entraîne des pénalités au taux légal. Les factures sont envoyées par email au service comptable de la menuiserie. Un état mensuel des interventions, des incidents et des sauvegardes réussies est joint à chaque facture.',
    ],
    'contrat-intervention' => [
        'document' => 'Contrat de maintenance informatique avec Infogérance du Maine',
        'section' => 'Délais d’intervention',
        'core' => 'Pour une panne bloquante (serveur arrêté, plus aucun poste ne fonctionne), le prestataire intervient dans un délai de 4 heures ouvrées après l’appel. Pour les autres incidents, le délai est de 2 jours ouvrés. Chaque jour de retard ouvre droit à une pénalité de 5 % de la redevance mensuelle.',
        'context' => 'Les pénalités sont plafonnées à 30 % de la redevance mensuelle et se déduisent de la facture suivante. Le délai court à partir de l’appel au support ou de l’envoi d’un message sur l’adresse dédiée. Le prestataire peut intervenir à distance s’il règle ainsi l’incident ; sinon, il se déplace dans les locaux de la menuiserie, à Angers, sans frais supplémentaires. Le prestataire tient un registre des incidents, consultable en ligne par la menuiserie. Une réunion de suivi a lieu chaque trimestre pour faire le point sur les incidents, les délais tenus et les améliorations proposées.',
    ],
    'devis-montant' => [
        'document' => 'Devis n° D-2026-114 de Bois & Outils Pro',
        'section' => 'Montant et validité',
        'core' => 'Devis pour une ponceuse à bande industrielle et un aspirateur d’atelier : montant total de 4 860 € HT, soit 5 832 € TTC. Le devis est valable 30 jours à compter du 2 décembre 2026. Un acompte de 30 % est demandé à la commande, le solde à la livraison.',
        'context' => 'Détail : ponceuse à bande industrielle, 3 990 € HT ; aspirateur d’atelier mobile, 870 € HT. Les prix comprennent la mise en service et une demi-journée de prise en main pour deux personnes. Le paiement se fait par virement. Passé le délai de validité, les prix peuvent être révisés en fonction des tarifs du fabricant. Le devis est établi par M. Julien Ferrand, technico-commercial de Bois & Outils Pro, joignable du lundi au vendredi. Il doit être retourné daté, signé et revêtu de la mention « bon pour accord » pour valoir commande.',
    ],
    'devis-livraison' => [
        'document' => 'Devis n° D-2026-114 de Bois & Outils Pro',
        'section' => 'Livraison et garantie',
        'core' => 'La livraison a lieu dans un délai de trois semaines après réception de l’acompte. Elle est offerte pour toute commande supérieure à 3 000 € HT. Le matériel est garanti deux ans, pièces et main-d’œuvre.',
        'context' => 'La garantie ne couvre pas l’usure normale des bandes abrasives ni les dégâts causés par une utilisation non conforme à la notice. Une machine de remplacement est prêtée si une réparation sous garantie dure plus de cinq jours ouvrés. Le client vérifie le matériel à la livraison et note ses réserves éventuelles sur le bon de livraison. La livraison se fait au rez-de-chaussée de l’atelier, du lundi au vendredi entre 8 h et 16 h, sur rendez-vous pris deux jours avant. Le fournisseur reprend gratuitement les emballages et l’ancienne machine si le client le demande lors de la commande.',
    ],
    'achats-seuils' => [
        'document' => 'Procédure d’achat',
        'section' => 'Seuils de validation',
        'core' => 'Tout achat est validé avant la commande selon son montant hors taxes : jusqu’à 1 500 € HT, par le chef d’atelier ; de 1 500 € à 3 000 € HT, par le gérant ; au-delà de 3 000 € HT, par la directrice financière, Mme Claire Odet, avec une validation écrite et au moins deux devis comparatifs.',
        'context' => 'Le montant à prendre en compte est celui de la commande entière : il est interdit de la découper en plusieurs petites commandes pour rester sous un seuil. Les achats urgents liés à la sécurité peuvent être engagés par le gérant seul, puis régularisés dans la semaine. Les abonnements et contrats de service suivent les mêmes seuils, calculés sur le montant annuel. Les validations se font dans l’outil de gestion des achats, qui garde la trace de la personne qui a validé et de la date. Un achat commandé sans la validation requise peut être refusé au paiement et reste alors à régler par la personne qui l’a commandé.',
    ],
    'achats-commande' => [
        'document' => 'Procédure d’achat',
        'section' => 'Bon de commande et archivage',
        'core' => 'Chaque achat validé donne lieu à un bon de commande numéroté, envoyé au fournisseur par le service comptable. La facture n’est payée que si elle correspond au bon de commande et au bon de livraison signé.',
        'context' => 'Les bons de commande, devis et factures sont archivés pendant dix ans dans le dossier comptable partagé. En cas d’écart entre la facture et la commande, le service comptable bloque le paiement et prévient l’acheteur, qui règle le litige avec le fournisseur. Les fournisseurs nouveaux transmettent un extrait Kbis et un RIB avant la première commande. Le bon de commande précise la quantité, le prix unitaire hors taxes, le délai de livraison et l’adresse de livraison. Une copie est envoyée au chef d’atelier pour qu’il prépare la réception du matériel.',
    ],
    'conges-demande' => [
        'document' => 'Règlement des congés',
        'section' => 'Demande de congés',
        'core' => 'Les congés de plus de cinq jours ouvrés se demandent au moins un mois à l’avance ; les congés plus courts, au moins une semaine à l’avance. L’entreprise ferme trois semaines en août : ces jours sont décomptés des congés payés.',
        'context' => 'La demande se fait dans l’outil de gestion du personnel ; le responsable répond sous huit jours. En cas de demandes simultanées sur une même période, la priorité va aux salariés ayant des enfants scolarisés, puis à l’ancienneté. Un congé accordé ne peut être annulé par l’entreprise moins d’un mois avant son début, sauf circonstances exceptionnelles. Les congés payés s’acquièrent à raison de 2,5 jours ouvrables par mois de travail effectif, du 1er juin au 31 mai. Le solde de chaque salarié est visible à tout moment dans l’outil de gestion du personnel.',
    ],
    'conges-rtt' => [
        'document' => 'Règlement des congés',
        'section' => 'Jours de RTT',
        'core' => 'Chaque salarié à temps plein dispose de 10 jours de RTT par année civile. Ils se posent avant le 31 décembre et ne sont pas reportables sur l’année suivante.',
        'context' => 'Cinq jours de RTT sont fixés par l’entreprise (ponts et veilles de fêtes), les cinq autres sont choisis par le salarié. Les salariés à temps partiel ont un nombre de jours calculé au prorata de leur temps de travail. Un jour de RTT se pose comme un jour de congé, dans l’outil de gestion du personnel, au moins 48 heures à l’avance. Les jours de RTT non posés au 31 décembre sont perdus, sauf si l’entreprise a refusé une demande faute de personnel : ils sont alors reportés jusqu’au 31 mars. Le calendrier des RTT fixés par l’entreprise est publié chaque année en janvier.',
    ],
    'teletravail' => [
        'document' => 'Note de service sur le télétravail',
        'section' => 'Règles générales',
        'core' => 'Les salariés des services administratifs peuvent télétravailler jusqu’à deux jours par semaine, après accord de leur responsable. Une indemnité de 2,50 € par jour de télétravail est versée avec le salaire du mois suivant.',
        'context' => 'Le télétravail n’est pas ouvert aux postes de l’atelier. Le salarié reste joignable aux horaires habituels et utilise l’ordinateur portable fourni par l’entreprise, connecté par le VPN. Le responsable peut demander une présence sur site un jour prévu en télétravail, en prévenant au moins 48 heures à l’avance. Un avenant au contrat de travail précise les jours de télétravail choisis et l’adresse du lieu de télétravail. Le salarié atteste disposer d’une connexion internet suffisante et d’une assurance habitation qui couvre cette activité.',
    ],
];
