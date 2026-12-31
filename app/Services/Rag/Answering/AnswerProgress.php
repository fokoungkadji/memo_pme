<?php

namespace App\Services\Rag\Answering;

use App\Ai\Data\GenerationResult;
use App\Enums\AnswerOutcome;
use App\Enums\ReservationPhase;
use App\Models\Conversation;
use App\Models\CreditReservation;
use App\Models\User;
use App\Services\Rag\ChunkMatch;
use Throwable;

/**
 * État interne d'une réponse en cours, partagé entre le flux et la fonction d'arrêt de PHP :
 * le texte déjà reçu, l'issue si elle est connue, si la réponse a déjà été réglée et enregistrée,
 * le dernier signe de vie donné (phase et heure, en secondes), et ce dont l'enregistrement a besoin
 * (conversation, extraits envoyés, résultat du modèle, erreur, minuteries).
 * Mutable volontairement (deux lecteurs du même état) ; ne sort jamais d'AskQuestion et de AnswerRecorder.
 *
 * @internal
 */
final class AnswerProgress
{
    public string $receivedText = '';

    public ?AnswerOutcome $outcome = null;

    /**
     * Vrai dès que la requête est réglée et la réponse enregistrée (une seule fois).
     */
    public bool $finished = false;

    public ReservationPhase $phase = ReservationPhase::Searching;

    public int $lastSignOfLife = 0;

    public ?Conversation $conversation = null;

    /**
     * @var list<ChunkMatch>
     */
    public array $sources = [];

    public ?GenerationResult $generation = null;

    /**
     * Tokens estimés du prompt envoyé (PromptTokenEstimator), pour estimer le coût d'une réponse sans compteurs (docs/ai.md § 26).
     */
    public ?int $promptTokens = null;

    public ?Throwable $failure = null;

    public ?int $answerMessageId = null;

    /**
     * Heures d'horloge monotone (hrtime, en nanosecondes) : début du traitement, premier texte reçu.
     */
    private readonly int $startedAt;

    private ?int $firstTextAt = null;

    public function __construct(
        public readonly User $user,
        public readonly CreditReservation $reservation,
    ) {
        $this->startedAt = hrtime(true);
    }

    public function markFirstText(): void
    {
        $this->firstTextAt ??= hrtime(true);
    }

    /**
     * Écarte le texte reçu mais jamais montré (arrêt demandé avant le premier morceau) : plus de texte, plus de premier mot.
     */
    public function discardReceivedText(): void
    {
        $this->receivedText = '';
        $this->firstTextAt = null;
    }

    public function durationMilliseconds(): int
    {
        return intdiv(hrtime(true) - $this->startedAt, 1_000_000);
    }

    public function firstTextMilliseconds(): ?int
    {
        return $this->firstTextAt === null ? null : intdiv($this->firstTextAt - $this->startedAt, 1_000_000);
    }
}
