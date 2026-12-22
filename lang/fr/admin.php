<?php

return [
    'user_deactivated' => 'Le compte a été désactivé : toutes ses sessions ont été fermées.',
    'user_reactivated' => 'Le compte a été réactivé.',
    'user_already_in_state' => 'Le compte était déjà dans cet état : rien n’a été changé.',
    'user_deleted' => 'Le compte et ses documents ont été supprimés.',
    'document_deleted' => 'Le document a été supprimé.',
    'email_mismatch' => 'L’adresse saisie ne correspond pas à celle du compte.',

    // Libellés des actions du journal (clé : nom du cas de App\Enums\ActivityAction).
    'actions' => [
        'Login' => 'Connexion',
        'Logout' => 'Déconnexion',
        'Register' => 'Création de compte',
        'LoginFailed' => 'Échec de connexion',
        'LoginLocked' => 'Connexion bloquée (trop d’essais)',
        'LoginInactive' => 'Connexion refusée (compte désactivé)',
        'EmailVerified' => 'Email validé',
        'PasswordResetRequested' => 'Lien de réinitialisation demandé',
        'PasswordReset' => 'Mot de passe réinitialisé',
        'ProfileUpdated' => 'Profil modifié',
        'EmailChanged' => 'Email modifié',
        'PasswordChanged' => 'Mot de passe modifié',
        'AccountDeleted' => 'Compte supprimé par son titulaire',
        'DocumentUpload' => 'Dépôt d’un document',
        'DocumentDelete' => 'Suppression d’un document',
        'AiRequest' => 'Requête IA',
        'CreditPurchase' => 'Achat de crédits',
        'AdminUserDeactivated' => 'Admin : compte désactivé',
        'AdminUserReactivated' => 'Admin : compte réactivé',
        'AdminUserDeleted' => 'Admin : compte supprimé',
        'AdminDocumentViewed' => 'Admin : document consulté',
        'AdminDocumentDeleted' => 'Admin : document supprimé',
        'AdminUserPromoted' => 'Rôle administrateur donné',
    ],
];
