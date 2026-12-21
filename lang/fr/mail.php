<?php

return [
    // Pas de nom ici : un nom saisi à l'inscription pourrait contenir du Markdown (lien de hameçonnage).
    'greeting' => 'Bonjour,',
    'salutation' => 'À bientôt sur :app',
    'verify' => [
        'subject' => 'Validez votre adresse email — :app',
        'intro' => 'Bienvenue sur :app. Pour activer votre compte, confirmez que cette adresse email est bien la vôtre.',
        'action' => 'Valider mon adresse email',
        'expiry' => 'Ce lien est valable :count minutes. Vous pourrez en demander un nouveau depuis l’application.',
        'ignore' => 'Si vous n’avez pas créé de compte ou modifié votre adresse, ignorez ce message : rien ne sera fait.',
    ],
    'reset' => [
        'subject' => 'Réinitialisation de votre mot de passe — :app',
        'intro' => 'Nous avons reçu une demande de réinitialisation du mot de passe de votre compte :app.',
        'action' => 'Choisir un nouveau mot de passe',
        'expiry' => 'Ce lien est valable :count minutes et ne peut servir qu’une seule fois.',
        'ignore' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message : votre mot de passe actuel reste inchangé.',
    ],
];
