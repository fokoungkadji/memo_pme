<?php

/*
 * Messages de la préparation d'une question (validation, limite, question en cours).
 * Les erreurs de l'IA sont dans lang/fr/ai.php, les crédits épuisés dans lang/fr/credits.php.
 * Le choix du message est fait par App\Services\Rag\Answering\AskQuestionErrorMessage.
 */

return [
    'question' => [
        'empty' => 'Écrivez votre question.',
        'too_long' => 'Votre question est trop longue (:max caractères au plus).',
    ],
    'errors' => [
        'too_many' => 'Vous avez posé beaucoup de questions en peu de temps. Réessayez dans :delay.',
        'in_progress' => 'Une question est déjà en cours. Attendez sa réponse avant d’en poser une autre.',
        'unexpected' => 'L’assistant n’a pas pu répondre. Réessayez dans un instant.',
        'empty_answer' => 'L’assistant n’a pas donné de réponse. Réessayez.',
    ],
    'sources' => [
        'document_deleted' => 'Document supprimé',
        'passage_changed' => 'Passage modifié depuis cette réponse',
    ],
];
