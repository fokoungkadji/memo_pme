<?php

namespace App\Services\Rag\Answering;

use App\Ai\Data\ChatMessage;
use App\Services\Rag\ChunkMatch;

/**
 * Prompt prêt à envoyer : les messages, les morceaux réellement transmis (numérotés [1]…[n]
 * dans cet ordre, parfois moins que ceux trouvés si le budget de tokens est dépassé) et le nombre
 * de tokens estimé (PromptTokenEstimator), et les textes qui doivent arrêter la génération.
 */
final readonly class BuiltPrompt
{
    /**
     * @param  list<ChatMessage>  $messages
     * @param  list<ChunkMatch>  $sources
     * @param  list<string>  $stop
     */
    public function __construct(
        public array $messages,
        public array $sources,
        public int $estimatedTokens,
        public array $stop = [],
    ) {}
}
