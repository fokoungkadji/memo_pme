<?php

namespace App\Services\Rag\Answering;

use App\Ai\Data\ChatMessage;
use App\Ai\Data\GenerationResult;
use App\Enums\AnswerOutcome;
use App\Models\CreditReservation;
use App\Models\User;
use App\Services\Rag\ChunkMatch;

/**
 * Ce qui circule d'une étape à l'autre de la chaîne de réponse : la question nettoyée,
 * puis ce que chaque étape calcule. Immuable : chaque `with…()` rend une copie.
 */
final readonly class AnswerContext
{
    /**
     * @param  list<float>  $queryVector  Embedding de la question (préfixe de requête appliqué).
     * @param  list<ChunkMatch>  $matches  Morceaux trouvés, du plus proche au plus lointain.
     * @param  list<ChatMessage>  $prompt  Messages envoyés au modèle.
     * @param  list<ChunkMatch>  $sources  Morceaux réellement transmis au modèle, numérotés [1]…[n] dans cet ordre.
     * @param  list<string>  $stopSequences  Textes qui arrêtent la génération (balises du prompt).
     */
    public function __construct(
        public User $user,
        public string $question,
        public CreditReservation $reservation,
        public array $queryVector = [],
        public array $matches = [],
        public array $prompt = [],
        public array $sources = [],
        public int $estimatedPromptTokens = 0,
        public array $stopSequences = [],
        public string $answerText = '',
        public ?GenerationResult $generation = null,
        public ?AnswerOutcome $outcome = null,
        public ?int $conversationId = null,
        public ?int $answerMessageId = null,
    ) {}

    /**
     * @param  list<float>  $queryVector
     */
    public function withQueryVector(array $queryVector): self
    {
        return $this->copy(['queryVector' => $queryVector]);
    }

    /**
     * @param  list<ChunkMatch>  $matches
     */
    public function withMatches(array $matches): self
    {
        return $this->copy(['matches' => $matches]);
    }

    public function withPrompt(BuiltPrompt $prompt): self
    {
        return $this->copy([
            'prompt' => $prompt->messages,
            'sources' => $prompt->sources,
            'estimatedPromptTokens' => $prompt->estimatedTokens,
            'stopSequences' => $prompt->stop,
        ]);
    }

    public function withAnswer(string $answerText, GenerationResult $generation): self
    {
        return $this->copy(['answerText' => $answerText, 'generation' => $generation]);
    }

    /**
     * Texte d'une réponse donnée sans appeler le modèle (aucun extrait) : le message de la cause.
     */
    public function withAnswerText(string $answerText): self
    {
        return $this->copy(['answerText' => $answerText]);
    }

    public function withOutcome(AnswerOutcome $outcome): self
    {
        return $this->copy(['outcome' => $outcome]);
    }

    public function withConversationId(int $conversationId): self
    {
        return $this->copy(['conversationId' => $conversationId]);
    }

    /**
     * Le message de la réponse enregistrée (null si l'enregistrement a échoué : la réponse reste valable).
     */
    public function withAnswerMessageId(?int $answerMessageId): self
    {
        return $this->copy(['answerMessageId' => $answerMessageId]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function copy(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }
}
