<?php

namespace App\Services\Rag\Answering;

use App\Enums\AnswerOutcome;
use App\Enums\AnswerStage;
use App\Enums\NoSourcesReason;
use App\Enums\NotFoundKind;
use App\Enums\ReservationPhase;
use App\Exceptions\AnswerStopped;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Exceptions\TooManyQuestionsException;
use App\Models\Conversation;
use App\Models\CreditReservation;
use App\Models\User;
use App\Services\CreditReservations;
use App\Services\Rag\Answering\Contracts\AnswerGenerator;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\Contracts\PromptBuilder;
use App\Services\Rag\Answering\Events\AnswerEvent;
use App\Services\Rag\Answering\Events\AnswerTextCorrected;
use App\Services\Rag\Answering\Events\NotFoundAnswered;
use App\Services\Rag\Answering\Events\QuestionSaved;
use App\Services\Rag\Answering\Events\SourcesCited;
use App\Services\Rag\Answering\Events\SourcesFound;
use App\Services\Rag\Answering\Events\StageReached;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\Answering\Events\TextHeld;
use Closure;
use Generator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Point d'entrée unique d'une question posée à l'assistant (docs/ai.md § 14).
 *
 * Étapes, dans l'ordre :
 * 1. nettoyage et validation (QuestionValidator) ;
 * 2. limite de questions par minute (QuestionRateLimiter) ;
 * 3. si la question continue une conversation, vérification qu'elle appartient à l'utilisateur
 *    (404 sinon, rien n'est consommé), puis réservation d'une requête (CreditReservations),
 *    AVANT tout appel à l'IA ;
 * 3 bis. enregistrement de la question (AnswerRecorder) : conversation et message ;
 * 4. embedding de la question avec le préfixe de requête (QuestionEmbedder) ;
 * 5. recherche des morceaux (ChunkRetriever : recherche hybride, docs/ai.md § 15) ;
 * 6. construction du prompt (PromptBuilder, docs/ai.md § 16), qui choisit les morceaux transmis (budget de
 *    tokens) : seuls ceux-là sont annoncés comme sources ;
 * 7. génération en flux (AnswerGenerator) ;
 * 8. règlement de la requête (confirmée ou rendue selon AnswerOutcome) puis enregistrement de la
 *    réponse (message, sources citées, requête IA, journal), une seule fois : à la fin du flux, à
 *    l'erreur, à l'arrêt de la lecture ou à l'arrêt de PHP, le premier des quatre.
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
        private readonly CitationParser $citations,
        private readonly AnswerRecorder $recorder,
        private readonly DocumentReadiness $readiness,
        private readonly NotFoundAnswer $notFound,
        private readonly AnswerCleaner $cleaner,
    ) {}

    /**
     * La réponse en flux. Arrêter la lecture (`break`) arrête la génération : la requête est
     * rendue si aucun mot n'a été reçu, gardée sinon. Le contexte final (`getReturn()`) porte
     * la réponse et son issue ; une erreur de l'IA remonte après le remboursement.
     *
     * @param  (Closure(int): void)|null  $onWaiting  Position dans la file d'attente (1 = en cours).
     * @param  int|null  $conversationId  Conversation à continuer (la sienne seulement), ou null pour en ouvrir une.
     * @return Generator<int, AnswerEvent, mixed, AnswerContext>
     *
     * @throws ValidationException question vide ou trop longue
     * @throws TooManyQuestionsException
     * @throws ModelNotFoundException conversation inconnue ou d'un autre compte (la même 404)
     * @throws QuestionAlreadyInProgressException
     * @throws InsufficientCreditsException
     */
    public function stream(User $user, string $question, ?Closure $onWaiting = null, ?int $conversationId = null): Generator
    {
        $cleanedQuestion = $this->validator->validate($question);
        $this->rateLimiter->hit($user);
        $conversation = $this->conversationFor($user, $conversationId);
        $reservation = $this->reservations->reserve($user);

        return $this->answer(new AnswerContext($user, $cleanedQuestion, $reservation), $conversation, $onWaiting);
    }

    /**
     * La réponse entière, sans flux (tests, API).
     *
     * @param  (Closure(int): void)|null  $onWaiting
     */
    public function ask(User $user, string $question, ?Closure $onWaiting = null, ?int $conversationId = null): AnswerContext
    {
        $stream = $this->stream($user, $question, $onWaiting, $conversationId);

        foreach ($stream as $event) {
            // Le flux est lu jusqu'au bout ; seul le contexte final compte ici.
        }

        return $stream->getReturn();
    }

    /**
     * La conversation à continuer, chargée par la relation de l'utilisateur : celle d'un autre compte
     * (administrateur compris) donne la même 404 qu'une conversation inexistante.
     */
    private function conversationFor(User $user, ?int $conversationId): ?Conversation
    {
        if ($conversationId === null) {
            return null;
        }

        $conversation = $user->conversations()->findOrFail($conversationId);
        Gate::forUser($user)->authorize('update', $conversation);

        return $conversation;
    }

    /**
     * @param  (Closure(int): void)|null  $onWaiting
     * @return Generator<int, AnswerEvent, mixed, AnswerContext>
     */
    private function answer(AnswerContext $context, ?Conversation $conversation, ?Closure $onWaiting): Generator
    {
        $reservation = $context->reservation;
        $progress = new AnswerProgress($context->user, $reservation);
        $progress->lastSignOfLife = now()->getTimestamp();
        $this->onShutdown(fn () => $this->finishOnce($progress));
        $waiting = function (int $position) use ($reservation, $progress, $onWaiting): void {
            $this->signOfLife($reservation, $progress, $position === 1 ? ReservationPhase::FirstWords : ReservationPhase::Queued);
            $onWaiting?->__invoke($position);
        };

        try {
            $saved = $this->recorder->recordQuestion($context->user, $context->question, $conversation);
            $progress->conversation = $saved->conversation;
            $context = $context->withConversationId($saved->conversation->id);
            yield new QuestionSaved($saved->conversation->id, $saved->message->id);

            // Aucun document prêt : inutile d'appeler l'IA (ni embedding, ni modèle), la requête est rendue.
            $blocking = $this->readiness->blockingReason($context->user);

            if ($blocking !== null) {
                return yield from $this->answerWithoutModel($context, $progress, $blocking);
            }

            yield new StageReached(AnswerStage::Searching);
            $context = $context->withQueryVector($this->embedder->embed($context->question));
            $context = $context->withMatches($this->retriever->retrieve($context));

            if ($context->matches === []) {
                return yield from $this->answerWithoutModel($context, $progress, NoSourcesReason::NothingFound);
            }

            $context = $context->withPrompt($this->promptBuilder->build($context));
            $progress->sources = $context->sources;
            $progress->promptTokens = $context->estimatedPromptTokens;
            // Seulement les morceaux transmis au modèle : jamais une source qu'il n'a pas lue.
            yield new SourcesFound($context->sources);
            yield new StageReached(AnswerStage::Generating);

            $this->signOfLife($reservation, $progress, ReservationPhase::Queued);
            $stream = $this->generator->generate($context, $waiting);

            // Le début du flux est retenu tant qu'il pourrait devenir la phrase « je ne trouve pas » :
            // elle n'est alors jamais diffusée. Un début qui s'en écarte est diffusé en entier. Seul le texte
            // diffusé compte pour l'issue (arrêt, erreur) et pour le premier mot : l'utilisateur n'a rien vu du reste.
            $held = '';
            $holding = true;

            foreach ($stream as $chunk) {
                $this->signOfLife($reservation, $progress, ReservationPhase::Streaming);

                if (! $holding) {
                    $progress->receivedText .= $chunk->text;
                    if ($chunk->text !== '') {
                        $progress->markFirstText();
                    }
                    yield new TextDelta($chunk->text);

                    continue;
                }

                $held .= $chunk->text;

                if (! $this->notFound->couldStillBecomePhrase($held)) {
                    $holding = false;
                    $progress->receivedText .= $held;
                    $progress->markFirstText();
                    yield new TextDelta($held);

                    continue;
                }

                // Sans cet événement, un arrêt demandé pendant que le début est retenu passerait inaperçu.
                yield new TextHeld;
            }

            $progress->generation = $stream->getReturn();
            $fullText = $progress->receivedText.($holding ? $held : '');
            // La structure du prompt recopiée est retirée AVANT la lecture de la phrase finale : celle-ci rogne les
            // guillemets en fin de texte, et mutilerait un `date="…"` resté devant elle.
            $reading = $this->notFound->read($this->cleaner->clean($fullText));

            if ($holding && $held !== '' && $reading->kind !== NotFoundKind::Exact) {
                $progress->receivedText = $fullText;
                if (trim($held) !== '') {
                    $progress->markFirstText();
                }
                yield new TextDelta($held);
            }

            // Texte déjà diffusé, puis texte final : phrase canonique, ou réponse sans sa phrase finale et sans
            // la structure du prompt recopiée. C'est le texte final qui est enregistré et dont les citations sont lues.
            $shownText = $progress->receivedText;
            $finalText = $reading->text;
            $progress->receivedText = $finalText;
            $progress->outcome = $reading->kind === NotFoundKind::Exact
                ? AnswerOutcome::NotFound
                : AnswerOutcome::fromAnswer($progress->receivedText);
            // Enregistré AVANT le dernier événement : le contexte rendu porte l'identifiant de la réponse.
            $this->finishOnce($progress);

            if ($reading->kind === NotFoundKind::Exact) {
                yield new NotFoundAnswered($finalText);
            } elseif ($finalText !== $shownText) {
                // Une réponse sans défaut n'émet rien : le texte affiché en direct n'est jamais remplacé pour rien.
                yield new AnswerTextCorrected($finalText);
            }

            if ($progress->outcome === AnswerOutcome::Answered) {
                yield new SourcesCited($this->citedSources($progress));
            }

            return $context
                ->withAnswer($progress->receivedText, $progress->generation)
                ->withOutcome($progress->outcome)
                ->withAnswerMessageId($progress->answerMessageId);
        } catch (AnswerStopped $stopped) {
            // Arrêt demandé (bouton « Arrêter », page fermée) : jamais une erreur. Pendant l'attente dans la file
            // comme pendant le texte, la requête est rendue si aucun mot n'a été diffusé, gardée sinon ; la place
            // de la file est rendue à la fermeture du flux. L'enregistrement a lieu AVANT le retour du contexte.
            // Un arrêt reçu après le règlement (réponse déjà terminée) garde l'issue déjà enregistrée.
            // Demandé avant l'arrivée du premier morceau : ce morceau n'a jamais été montré, il est écarté.
            if ($stopped->beforeFirstText) {
                $progress->discardReceivedText();
            }

            $this->cleanReceivedText($progress);
            $progress->outcome ??= AnswerOutcome::fromStop($progress->receivedText);
            $this->finishOnce($progress);

            return $context
                ->withAnswerText($progress->receivedText)
                ->withOutcome($progress->outcome)
                ->withAnswerMessageId($progress->answerMessageId);
        } catch (Throwable $exception) {
            $progress->failure = $exception;
            $this->cleanReceivedText($progress);
            $progress->outcome = AnswerOutcome::fromError($progress->receivedText);

            throw $exception;
        } finally {
            $this->finishOnce($progress);
        }
    }

    /**
     * « Je ne trouve pas » sans appeler le modèle (aucun document prêt, ou aucun passage trouvé) : la
     * requête est rendue, la réponse enregistrée (statut `not_found`, sans extrait, sans requête IA).
     *
     * @return Generator<int, AnswerEvent, mixed, AnswerContext>
     */
    private function answerWithoutModel(AnswerContext $context, AnswerProgress $progress, NoSourcesReason $reason): Generator
    {
        $message = $reason->message();
        $progress->receivedText = $message;
        $progress->outcome = AnswerOutcome::NoSources;
        $this->finishOnce($progress);

        yield new NotFoundAnswered($message, $reason);

        return $context
            ->withAnswerText($message)
            ->withOutcome(AnswerOutcome::NoSources)
            ->withAnswerMessageId($progress->answerMessageId);
    }

    /**
     * Les extraits que le texte cite vraiment, dans l'ordre de leurs numéros.
     *
     * @return list<CitedSource>
     */
    private function citedSources(AnswerProgress $progress): array
    {
        $numbers = $this->citations->parse($progress->receivedText, count($progress->sources))->numbers;
        sort($numbers);

        return array_map(function (int $number) use ($progress): CitedSource {
            $match = $progress->sources[$number - 1];

            return new CitedSource($number, $match->documentId, $match->documentTitle, $match->chunkId, $match->startOffset, $match->endOffset);
        }, $numbers);
    }

    /**
     * Fin brutale de PHP au milieu de la réponse (erreur fatale, durée maximale d'exécution,
     * navigateur fermé) : le `finally` du flux ne s'exécute pas, la fonction d'arrêt règle la
     * requête et enregistre la réponse à sa place. Un processus tué (SIGKILL) n'exécute ni l'un ni l'autre : la réservation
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
     * Règle la requête puis enregistre la réponse, une seule fois (fin du flux, erreur, arrêt de la
     * lecture ou arrêt de PHP, le premier des quatre). Sans issue, l'appelant a arrêté la lecture
     * (bouton « Arrêter », page fermée). Le règlement passe en premier : un crédit ne dépend jamais de
     * l'écriture de l'historique, qui ne lève jamais d'erreur.
     */
    private function finishOnce(AnswerProgress $progress): void
    {
        if ($progress->finished) {
            return;
        }

        $progress->finished = true;
        $this->cleanReceivedText($progress);
        $outcome = $progress->outcome ?? AnswerOutcome::fromStop($progress->receivedText);
        $this->settle($progress->reservation, $outcome);

        $citations = $this->citations->parse($progress->receivedText, count($progress->sources));
        $progress->answerMessageId = $this->recorder->recordAnswer($progress, $outcome, $citations)?->id;
    }

    /**
     * Le texte enregistré est toujours le texte nettoyé, quelle que soit la fin de la réponse (fin normale, arrêt,
     * erreur après quelques mots, fin brutale de PHP). Sans effet sur un texte déjà nettoyé.
     */
    private function cleanReceivedText(AnswerProgress $progress): void
    {
        $progress->receivedText = $this->cleaner->clean($progress->receivedText);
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
