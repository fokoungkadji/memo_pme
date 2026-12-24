<?php

namespace App\Enums;

/**
 * Où en est une question dont la requête est réservée, pour son signe de vie
 * (CreditReservations::keepAlive()).
 *
 * Chaque phase fixe deux délais, comptés depuis le dernier signe de vie :
 * - `blockSeconds()` : tant qu'il court, le compte ne peut pas poser d'autre question.
 *   C'est le plus long silence normal de la phase (un essai complet d'un appel à l'IA,
 *   connexion comprise). Passé ce délai, un processus tué (SIGKILL) ne bloque plus le
 *   compte. Une nouvelle tentative après un échec peut le dépasser : une deuxième question
 *   passerait alors, avec sa propre requête (choix assumé : un compte n'est jamais bloqué
 *   plusieurs minutes par un processus mort) ;
 * - `abandonSeconds()` : au-delà, la question est abandonnée à coup sûr et sa requête est
 *   rendue (ai:release-stale-reservations). C'est le pire cas de la phase (tous les essais)
 *   plus une marge : un processus encore vivant n'est jamais remboursé sous lui.
 */
enum ReservationPhase: string
{
    /** Embedding de la question, recherche, prompt. */
    case Searching = 'searching';

    /** Attente dans la file : un signe de vie à chaque vérification (chaque seconde). */
    case Queued = 'queued';

    /** Tour arrivé, requête envoyée au modèle : silence jusqu'au premier mot (lecture du prompt). */
    case FirstWords = 'first_words';

    /** Le texte arrive : un signe de vie à chaque morceau. */
    case Streaming = 'streaming';

    /**
     * Marge ajoutée au pire cas de chaque phase avant de rendre la requête.
     */
    public const int ABANDON_MARGIN_SECONDS = 30;

    /**
     * Plus long silence normal entre deux morceaux de texte.
     */
    public const int SHORT_SILENCE_SECONDS = 30;

    /**
     * Plus long silence normal dans la file (une vérification par seconde, ticket perdu après 10 s).
     */
    public const int QUEUE_SILENCE_SECONDS = 15;

    public function blockSeconds(): int
    {
        return match ($this) {
            self::Searching => self::oneAttempt('ai.embeddings'),
            self::Queued => self::QUEUE_SILENCE_SECONDS,
            self::FirstWords => self::oneAttempt('ai.llm'),
            self::Streaming => self::SHORT_SILENCE_SECONDS,
        };
    }

    public function abandonSeconds(): int
    {
        $worstCase = match ($this) {
            self::Searching => self::allAttempts('ai.embeddings'),
            self::Queued => self::QUEUE_SILENCE_SECONDS,
            self::FirstWords => self::allAttempts('ai.llm'),
            // Après le premier mot, aucune nouvelle tentative : un seul délai de silence.
            self::Streaming => self::llmTimeout(),
        };

        return $worstCase + self::ABANDON_MARGIN_SECONDS;
    }

    private static function llmTimeout(): int
    {
        return max(1, (int) config('ai.llm.timeout'));
    }

    /**
     * Un essai d'un appel à l'IA : connexion, puis silence jusqu'à la réponse.
     */
    private static function oneAttempt(string $section): int
    {
        return max(1, (int) config($section.'.connect_timeout')) + max(1, (int) config($section.'.timeout'));
    }

    /**
     * Tous les essais d'un appel à l'IA : chaque essai complet + attente plafonnée entre deux.
     */
    private static function allAttempts(string $section): int
    {
        $attempts = max(1, (int) config($section.'.retry.max_attempts'));
        $pause = (int) ceil(max(0, (int) config($section.'.retry.max_delay_ms')) / 1000);

        return $attempts * self::oneAttempt($section) + ($attempts - 1) * $pause;
    }
}
