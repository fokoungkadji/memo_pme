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
    'not_found' => [
        'no_documents' => 'Vous n’avez encore aucun document. Déposez-en depuis la page Documents pour poser vos questions.',
        'documents_preparing' => 'Vos documents sont en cours de préparation, réessayez dans quelques instants.',
        'documents_unusable' => 'Aucun de vos documents n’a pu être préparé. Ouvrez la page Documents pour voir ce qui a échoué.',
        'nothing_found' => 'Je ne trouve pas cette information dans vos documents.',
    ],
    'sources' => [
        'title' => '{1} Source|[2,*] Sources',
        'number' => 'Source :number : ',
        'go_to' => 'Aller à la source :number',
        'consulted' => 'Extraits consultés (non cités par l’assistant)',
        'document_deleted' => 'Document supprimé',
        'passage_changed' => 'Ce passage a changé depuis la réponse',
        'show_passage' => 'Lire le passage entier',
        'hide_passage' => 'Réduire le passage',
    ],
    'chat' => [
        'description' => 'Posez vos questions en langage naturel : les réponses viennent uniquement de vos documents.',
        'new_conversation' => 'Nouvelle conversation',
        'conversation' => 'Conversation',
        'you' => 'Vous',
        'assistant' => 'Assistant',
        'question_label' => 'Votre question',
        'placeholder' => 'Posez votre question…',
        'send' => 'Envoyer',
        'hint' => 'Entrée pour envoyer, Maj+Entrée pour un retour à la ligne.',
        'thinking' => 'L’assistant prépare sa réponse…',
        'older_hidden' => 'Seuls les :count derniers messages de cette conversation sont affichés.',
        'jump_to_latest' => 'Aller aux derniers messages',
        'near_limit' => 'Vous approchez de la longueur maximale de la question.',
        'over_limit' => 'La question dépasse la longueur maximale.',
        'interrupted' => 'Réponse interrompue : elle peut être incomplète.',
        'stopped' => 'Réponse arrêtée.',
        'stop' => 'Arrêter',
        'stopping' => 'Arrêt en cours…',
        'stop_hint' => 'Échap pour arrêter la réponse.',
        'retry' => 'Réessayer',
        'live' => [
            'started' => 'Réponse en cours.',
            'steps' => [
                'searching' => 'Recherche dans vos documents',
                'reading' => 'Lecture des extraits',
                'writing' => 'Rédaction de la réponse',
            ],
            'queue' => '{1} :count question avant la vôtre|[2,*] :count questions avant la vôtre',
            'sources_cited' => '{1} :count source citée.|[2,*] :count sources citées.',
        ],
        'buy_requests' => 'Voir les crédits et achats',
        'first_question' => [
            'title' => 'Posez votre première question',
            'text' => 'L’assistant répond à partir de vos documents, et seulement à partir d’eux. Choisissez un exemple ou écrivez votre question.',
            'examples_label' => 'Exemples de questions',
        ],
        'examples' => [
            'Quel est le délai de préavis ?',
            'Quelles sont les règles de sécurité à respecter ?',
            'Comment poser une demande de congés ?',
            'Qui contacter en cas de problème ?',
        ],
        'blocked' => [
            'no_documents' => [
                'title' => 'Aucun document pour le moment',
                'action' => 'Déposer un document',
            ],
            'documents_preparing' => [
                'title' => 'Vos documents sont en préparation',
                'action' => 'Voir mes documents',
            ],
            'documents_unusable' => [
                'title' => 'Vos documents n’ont pas pu être préparés',
                'action' => 'Voir mes documents',
            ],
            'composer' => 'La saisie sera disponible dès que l’un de vos documents sera prêt.',
            'placeholder' => 'Saisie indisponible',
        ],
    ],
];
