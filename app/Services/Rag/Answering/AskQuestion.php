<?php

namespace App\Services\Rag\Answering;

use App\Enums\AnswerOutcome;
use App\Enums\AnswerStage;
use App\Enums\ReservationPhase;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Exceptions\TooManyQuestionsException;
use App\Models\CreditReservation;
use App\Models\User;
use App\Services\CreditReservations;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\Events\AnswerEvent;
use App\Services\Rag\Answering\Events\SourcesFound;
use App\Services\Rag\Answering\Events\StageReached;
use App\Services\Rag\Answering\Events\TextDelta;
use Closure;
use Generator;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Point d'entrée unique d'une question posée à l'assistant (tâche 20.1).
 *
 * Étapes, dans l'ordre :
 * 1. nettoyage et validation (QuestionValidator) ;
 * 2. limite de questions par minute (QuestionRateLimiter) ;
 * 3. réservation d'une requête (CreditReservations), AVANT tout appel à l'IA ;
 * 4. embedding de la question avec le préfixe de requête (QuestionEmbedder) ;
 * 5. recherche des morceaux (ChunkRetriever : recherche hybride, tâche 20.2) ;
 * 6. construction du prompt (PromptBuilder, tâche 20.3), qui choisit les morceaux transmis (budget de
 *    tokens) : seuls ceux-là sont annoncés comme sources ;
 * 7. génération en flux (AnswerGenerator, enregistrement à la tâche 20.4) ;
 * 8. règlement de la requête : confirmée ou rendue selon AnswerOutcome, une seule fois.
 *
 * Les étapes 1 à 3 ont lieu dès l'appel de `stream()` : une erreur de validation, de limite ou
 * de crédits est levée tout de suite, et une réservation n'existe que si le flux est rendu.
 * Les étapes 4 à 8 se déroulent pendant la lecture du flux. Un flux jamais lu garde sa
 * réservation jusqu'à `ai:release-stale-reservations` (un générateur jamais démarré n'exécute
 * pas son `finally`).
 */
class AskQuestion
{
    /**
     * Intervalle minimal entre deux signes de vie d'une même phase (écritures en base).
     */
    public const int SIGN_OF_LIFE_INTERVAL_SECONDS = 5;

    public function __construct(
        private readonly QuestionValidator $validator,
        private readonly QuestionRateLimiter $rateLimiter,
        private readonly CreditReservations $reservations,
        private readonly QuestionEmbedder $embedder,
        private readonly ChunkRetriever $retriever,
        private readonly PromptBuilder $promptBuilder,
        private readonly AnswerGenerator $generator,
    ) {}

    /**
     * La réponse en flux. Arrêter la lecture (`break`) arrête la génération : la requête est
     * rendue si aucun mot n'a été reçu, gardée sinon. Le contexte final (`getReturn()`) porte
     * la réponse et son issue ; une erreur de l'IA remonte après le remboursement.
     *
     * @param  (Closure(int): void)|null  $onWaiting  Position dans la file d'attente (1 = en cours).
     * @return Generator<int, AnswerEvent, mixed, AnswerContext>
     *
     * @throws ValidationException question vide ou trop longue
     * @throws TooManyQuestionsException
     * @throws QuestionAlreadyInProgressException
     * @throws InsufficientCreditsException
     */
    public function stream(User $user, string $question, ?Closure $onWaiting = null): Generator
    {
        $cleanedQuestion = $this->validator->validate($question);
        $this->rateLimiter->hit($user);
        $reservation = $this->reservations->reserve($user);

        return $this->answer(new AnswerContext($user, $cleanedQuestion, $reservation), $onWaiting);
    }

    /**
     * La réponse entière, sans flux (tests, API).
     *
     * @param  (Closure(int): void)|null  $onWaiting
     */
    public function ask(User $user, string $question, ?Closure $onWaiting = null): AnswerContext
    {
        $stream = $this->stream($user, $question, $onWaiting);

        foreach ($stream as $event) {
            // Le flux est lu jusqu'au bout ; seul le contexte final compte ici.
        }

        return $stream->getReturn();
    }

    /**
     * @param  (Closure(int): void)|null  $onWaiting
     * @return Generator<int, AnswerEvent, mixed, AnswerContext>
     */
    private function answer(AnswerContext $context, ?Closure $onWaiting): Generator
    {
        $progress = new AnswerProgress;
        $progress->lastSignOfLife = now()->getTimestamp();
        $reservation = $context->reservation;
        $this->onShutdown(fn () => $this->settleOnce($reservation, $progress));
        $waiting = function (int $position) use ($reservation, $progress, $onWaiting): void {
            $this->signOfLife($reservation, $progress, $position === 1 ? ReservationPhase::FirstWords : ReservationPhase::Queued);
            $onWaiting?->__invoke($position);
        };

        try {
            yield new StageReached(AnswerStage::Searching);
            $context = $context->withQueryVector($this->embedder->embed($context->question));
            $context = $context->withMatches($this->retriever->retrieve($context));
            $context = $context->withPrompt($this->promptBuilder->build($context));
            // Seulement les morceaux transmis au modèle : jamais une source qu'il n'a pas lue.
            yield new SourcesFound($context->sources);
            yield new StageReached(AnswerStage::Generating);

            $this->signOfLife($reservation, $progress, ReservationPhase::Queued);
            $stream = $this->generator->generate($context, $waiting);

            foreach ($stream as $chunk) {
                $this->signOfLife($reservation, $progress, ReservationPhase::Streaming);
                $progress->receivedText .= $chunk->text;
                yield new TextDelta($chunk->text);
            }

            $progress->outcome = AnswerOutcome::fromAnswer($progress->receivedText);

            return $context->withAnswer($progress->receivedText, $stream->getReturn())->withOutcome($progress->outcome);
        } catch (Throwable $exception) {
            $progress->outcome = AnswerOutcome::fromError($progress->receivedText);

            throw $exception;
        } finally {
            $this->settleOnce($reservation, $progress);
        }
    }

    /**
     * Fin brutale de PHP au milieu de la réponse (erreur fatale, durée maximale d'exécution,
     * navigateur fermé) : le `finally` du flux ne s'exécute pas, la fonction d'arrêt règle la
     * requête à sa place. Un processus tué (SIGKILL) n'exécute ni l'un ni l'autre : la réservation
     * est alors rendue par ai:release-stale-reservations.
     *
     * @param  Closure(): void  $callback
     */
    protected function onShutdown(Closure $callback): void
    {
        register_shutdown_function($callback);
    }

    /**
     * Signe de vie : à chaque changement de phase, puis au plus un toutes les
     * SIGN_OF_LIFE_INTERVAL_SECONDS. Ne lève jamais : une panne du signe de vie ne doit pas
     * couper la réponse (au pire, la question cesse de bloquer le compte plus tôt).
     */
    private function signOfLife(CreditReservation $reservation, AnswerProgress $progress, ReservationPhase $phase): void
    {
        $now = now()->getTimestamp();

        if ($phase === $progress->phase && $now - $progress->lastSignOfLife < self::SIGN_OF_LIFE_INTERVAL_SECONDS) {
            return;
        }

        $progress->phase = $phase;
        $progress->lastSignOfLife = $now;

        try {
            $this->reservations->keepAlive($reservation, $phase);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Règle la requête une seule fois (fin du flux ou arrêt de PHP, le premier des deux). Sans
     * issue, l'appelant a arrêté la lecture (bouton « Arrêter », page fermée).
     */
    private function settleOnce(CreditReservation $reservation, AnswerProgress $progress): void
    {
        if ($progress->settled) {
            return;
        }

        $progress->settled = true;
        $this->settle($reservation, $progress->outcome ?? AnswerOutcome::fromStop($progress->receivedText));
    }

    /**
     * Ne lève jamais : l'erreur d'origine doit remonter. Une réservation qui n'a pas pu être
     * réglée sera rendue par ai:release-stale-reservations.
     */
    private function settle(CreditReservation $reservation, AnswerOutcome $outcome): void
    {
        try {
            $settled = $outcome->keepsRequest()
                ? $this->reservations->confirm($reservation)
                : $this->reservations->refund($reservation);

            if (! $settled) {
                Log::warning('Réservation de requête déjà réglée.', [
                    'reservation' => $reservation->id,
                    'outcome' => $outcome->value,
                ]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
