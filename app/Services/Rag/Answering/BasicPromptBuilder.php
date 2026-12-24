<?php

namespace App\Services\Rag\Answering;

use App\Ai\Data\ChatMessage;
use App\Services\Rag\Answering\Contracts\PromptBuilder;

/**
 * Prompt PROVISOIRE (tâche 20.1) : une consigne courte, les extraits numérotés avec le titre
 * de leur document, puis la question. La tâche 20.3 le remplace (consigne complète, date des
 * documents, réponse « je ne trouve pas »).
 */
class BasicPromptBuilder implements PromptBuilder
{
    public const string INSTRUCTIONS = 'Tu es l’assistant documentaire de Mémo_PME. Réponds en français, '
        .'uniquement à partir des extraits fournis. Si les extraits ne contiennent pas la réponse, dis-le simplement.';

    public const string NO_EXTRACT = 'Aucun extrait trouvé dans les documents.';

    public function build(AnswerContext $context): array
    {
        $extracts = [];

        foreach ($context->matches as $index => $match) {
            $extracts[] = '['.($index + 1).'] '.$match->documentTitle."\n".$match->content;
        }

        $body = 'Extraits des documents'."\n\n"
            .($extracts === [] ? self::NO_EXTRACT : implode("\n\n", $extracts))
            ."\n\n".'Question'."\n".$context->question;

        return [ChatMessage::system(self::INSTRUCTIONS), ChatMessage::user($body)];
    }
}
