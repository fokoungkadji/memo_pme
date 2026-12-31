<?php

namespace App\Services\Rag\Answering\Contracts;

use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\BuiltPrompt;

/**
 * Construit les messages envoyés au modèle à partir de la question et des morceaux trouvés
 * (jamais un document entier) : RagPromptBuilder (docs/ai.md § 16). Rend aussi les morceaux
 * réellement transmis, qui deviennent les sources de la réponse.
 */
interface PromptBuilder
{
    public function build(AnswerContext $context): BuiltPrompt;
}
