<?php

return [
    // Pas de nom ici : un nom saisi à l'inscription pourrait contenir du Markdown (lien de hameçonnage).
    'greeting' => 'Bonjour,',
    'salutation' => 'À bientôt sur :app',
    'verify' => [
        'subject' => 'Validez votre adresse email — :app',
        'intro' => 'Bienvenue sur :app. Pour activer votre compte, confirmez que cette adresse email est bien la vôtre.',
        'intro_changed' => 'Confirmez votre nouvelle adresse email pour continuer à utiliser :app.',
        'action' => 'Valider mon adresse email',
        'expiry' => 'Ce lien est valable :count minutes. Vous pourrez en demander un nouveau depuis l’application.',
        'ignore' => 'Si vous n’avez pas créé de compte ou modifié votre adresse, ignorez ce message : rien ne sera fait.',
    ],
    'reset' => [
        'subject' => 'Réinitialisation de votre mot de passe — :app',
        'intro' => 'Nous avons reçu une demande de réinitialisation du mot de passe de votre compte :app.',
        'action' => 'Choisir un nouveau mot de passe',
        'expiry' => 'Ce lien est valable :count minutes et ne peut servir qu’une seule fois.',
        'ignore' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message : votre mot de passe actuel reste inchangé.',
    ],
    // Facture de démonstration (tâche 16) : texte court, PDF en pièce jointe. L'offre vient de la
    // configuration (jamais d'une saisie), donc sans risque de Markdown injecté.
    'invoice' => [
        'subject' => 'Votre facture :number — :app',
        'intro' => 'Merci pour votre achat « :label » (:total TTC).',
        'renewal_intro' => 'Votre abonnement « :label » a été renouvelé (:total TTC).',
        'attached' => 'Votre facture :number est en pièce jointe, au format PDF. Vous la retrouverez aussi dans l’historique de vos achats.',
        'demo' => 'Document de démonstration : le paiement est simulé, la facture n’a aucune valeur comptable.',
        'action' => 'Voir mes achats',
    ],
    // Alerte seulement : ni la nouvelle adresse ni lien (pas d'annulation par email).
    'email_changed' => [
        'subject' => 'Votre adresse email a été modifiée — :app',
        'intro' => 'L’adresse email de votre compte :app a été remplacée le :date. Ce message est envoyé à votre ancienne adresse, qui ne recevra plus les emails du compte.',
        'warning' => 'Si vous n’êtes pas à l’origine de ce changement, votre compte est peut-être utilisé par quelqu’un d’autre : écrivez sans attendre à l’administrateur de :app (:email).',
    ],
];
