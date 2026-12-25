<?php

namespace App\Services\Rag\Answering;

use App\Ai\Data\ChatMessage;

/**
 * Estimation PESSIMISTE du nombre de tokens d'un prompt, sans tokenizer (aucune dépendance) :
 * un token pour BYTES_PER_TOKEN octets UTF-8 (les lettres accentuées comptent double), plus le
 * gabarit de chaque message (en-têtes du modèle de chat de llama3.2).
 *
 * Calibrée sur les vrais comptes d'Ollama (prompt_eval_count, llama3.2) des questions du corpus de
 * démonstration : 3,04 à 3,42 octets par token (3,04 pour un tableau de nombres, le plus dense).
 * 2,5 surestime donc de 20 à 35 %. Mieux vaut surestimer : un prompt plus long que num_ctx est coupé
 * par le début (la consigne) sans erreur. Mesures : scripts/rag-eval/RAPPORT.md § 14.
 */
class PromptTokenEstimator
{
    public const float BYTES_PER_TOKEN = 2.5;

    /**
     * Gabarit d'un message (début, rôle, fin) dans le modèle de chat.
     */
    public const int MESSAGE_OVERHEAD_TOKENS = 8;

    /**
     * Début de la réponse (en-tête de l'assistant) et marqueur de début du texte.
     */
    public const int PROMPT_OVERHEAD_TOKENS = 8;

    public function forText(string $text): int
    {
        return (int) ceil(strlen($text) / self::BYTES_PER_TOKEN);
    }

    /**
     * @param  list<ChatMessage>  $messages
     */
    public function forMessages(array $messages): int
    {
        $tokens = self::PROMPT_OVERHEAD_TOKENS;

        foreach ($messages as $message) {
            $tokens += self::MESSAGE_OVERHEAD_TOKENS + $this->forText($message->content);
        }

        return $tokens;
    }
}
