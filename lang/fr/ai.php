<?php

/*
 * Messages montrés à l'utilisateur quand l'assistant ne peut pas répondre. Aucun détail
 * technique (serveur, code HTTP, texte d'erreur du fournisseur) : tout cela reste dans
 * les journaux. Le choix du message est fait par App\Ai\AiErrorMessage.
 */

return [
    'errors' => [
        'busy' => 'L’assistant est très sollicité en ce moment. Réessayez dans une minute.',
        'queue' => 'De nombreuses questions sont en cours. Réessayez dans une minute.',
        'timeout' => 'L’assistant met trop de temps à répondre. Réessayez dans un instant.',
        'misconfigured' => 'L’assistant est indisponible pour le moment.',
        'unavailable' => 'L’assistant est momentanément indisponible. Réessayez dans quelques minutes.',
        'invalid' => 'L’assistant a renvoyé une réponse inutilisable. Réessayez dans un instant.',
        'interrupted' => 'La réponse a été interrompue. Voici ce qui a pu être généré :',
    ],
];
