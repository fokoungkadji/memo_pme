<?php

namespace App\Ai\Contracts;

use App\Ai\Data\ChatMessage;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use Generator;

/**
 * Modèle de génération de texte. Le code métier ne connaît que ce contrat :
 * l'implémentation est choisie par LLM_PROVIDER (App\Ai\AiProviderFactory).
 *
 * Sans options, les réglages de config/ai.php s'appliquent (GenerationOptions::fromConfig()).
 * Une liste de messages vide est refusée (InvalidArgumentException).
 */
interface TextGenerator
{
    /**
     * Attend la réponse complète.
     *
     * @param  list<ChatMessage>  $messages
     */
    public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult;

    /**
     * Donne la réponse morceau par morceau, au fur et à mesure de la génération.
     * Une fois tous les morceaux lus, `getReturn()` donne le résultat final
     * (texte complet, tokens, durée). Arrêter la lecture (`break`) abandonne la génération.
     *
     * @param  list<ChatMessage>  $messages
     * @return Generator<int, TextChunk, mixed, GenerationResult>
     */
    public function stream(array $messages, ?GenerationOptions $options = null): Generator;
}
