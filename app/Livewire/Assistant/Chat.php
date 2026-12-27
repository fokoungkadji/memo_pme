<?php

namespace App\Livewire\Assistant;

use App\Ai\Exceptions\AiProviderException;
use App\Enums\AnswerOutcome;
use App\Enums\AnswerStage;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Exceptions\AnswerStopped;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Exceptions\TooManyQuestionsException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\AnswerSegment;
use App\Services\Rag\Answering\AnswerTextSegmenter;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\AskQuestionErrorMessage;
use App\Services\Rag\Answering\DocumentReadiness;
use App\Services\Rag\Answering\Events\AnswerEvent;
use App\Services\Rag\Answering\Events\AnswerTextCorrected;
use App\Services\Rag\Answering\Events\NotFoundAnswered;
use App\Services\Rag\Answering\Events\QuestionSaved;
use App\Services\Rag\Answering\Events\SourcesCited;
use App\Services\Rag\Answering\Events\SourcesFound;
use App\Services\Rag\Answering\Events\StageReached;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\Answering\MessageSourceReader;
use App\Services\Rag\Answering\MessageSourceSet;
use App\Support\ChatStopSignal;
use App\Support\ClientConnection;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Page du chat de l'assistant : le fil d'une conversation, la zone de saisie et la réponse en direct
 * (tâches 21.1 et 21.2).
 *
 * Tout passe par `AskQuestion` (validation, limite de débit, crédits, réservation, enregistrement) :
 * la page ne fait que lire ses événements et les montrer. Pendant l'action `send()`, la requête
 * Livewire reste ouverte et envoie la réponse au fil de l'eau (`wire:stream`, via `LiveOutput`) :
 * l'indicateur d'étapes (`progress`), le texte (`answer`) et une annonce pour les lecteurs d'écran
 * (`announce`). À la fin, Livewire redessine le fil depuis la base : l'état final est toujours celui
 * qui est enregistré.
 *
 * Arrêt : le bouton appelle la route `assistant.stop`, qui pose un drapeau de cache (`ChatStopSignal`) ;
 * la réponse en cours le lit après chaque événement et à chaque tour d'attente dans la file. Un onglet
 * fermé (`ClientConnection::isAborted()`, constaté à l'envoi suivant) s'arrête de la même façon. Dans
 * les deux cas, `AnswerStopped` est lancée DANS la chaîne : `AskQuestion` règle la requête (rendue sans
 * mot diffusé, gardée sinon), enregistre le texte partiel et libère la place de la file.
 *
 * Rien n'y vient du navigateur sauf le texte de la question et un jeton d'arrêt : la conversation est
 * un identifiant `#[Locked]`, rechargé à chaque requête par la relation de l'utilisateur (404 pour un
 * autre compte, administrateur compris) puis soumis à la `ConversationPolicy`. « Réessayer » relit la
 * question dans la conversation du compte : le navigateur n'envoie que l'identifiant du message en échec.
 */
#[Layout('components.layouts.app')]
#[Title('Assistant')]
class Chat extends Component
{
    /** Nombre de messages chargés (les plus récents) ; la pagination de l'historique est la tâche 21.4. */
    public const int MESSAGES_LIMIT = 100;

    /** Étapes de l'indicateur de la réponse en direct. */
    private const int STEP_SEARCHING = 1;

    private const int STEP_READING = 2;

    private const int STEP_WRITING = 3;

    /** Marge ajoutée à l'attente de la file, au modèle et à l'embedding pour la durée maximale de la requête. */
    private const int TIME_LIMIT_MARGIN_SECONDS = 120;

    #[Locked]
    public ?int $conversationId = null;

    public string $question = '';

    /**
     * Le refus est une erreur de crédits : le message est suivi d'un lien vers la page Crédits.
     */
    #[Locked]
    public bool $needsCredits = false;

    private ?Conversation $loadedConversation = null;

    private LiveOutput $output;

    private ChatStopSignal $stopSignal;

    private ClientConnection $connection;

    /** Jeton d'arrêt de l'envoi en cours (vide : cet envoi ne peut pas être arrêté par le bouton). */
    private string $stopToken = '';

    private ?int $queueAhead = null;

    private int $announcedStep = 0;

    public function boot(LiveOutput $output, ChatStopSignal $stopSignal, ClientConnection $connection): void
    {
        $this->output = $output;
        $this->stopSignal = $stopSignal;
        $this->connection = $connection;
    }

    public function mount(?int $conversation = null): void
    {
        if ($conversation !== null) {
            $this->conversationId = $this->conversation($conversation)->id;
        }
    }

    /**
     * Pose la question. Les refus d'avant l'enregistrement (validation, limite, crédits, question en
     * cours, aucun document prêt) s'affichent à côté de la saisie, texte gardé ; un échec du modèle
     * laisse la réponse en échec dans l'historique, texte gardé aussi.
     *
     * @param  string  $token  Jeton tiré par la page à chaque envoi, pour que « Arrêter » vise CETTE réponse.
     */
    public function send(AskQuestion $askQuestion, DocumentReadiness $readiness, string $token = ''): void
    {
        $context = $this->answer($this->question, $token, $askQuestion, $readiness);

        if ($context !== null && ! $this->keepsQuestion($context)) {
            $this->question = '';
        }
    }

    /**
     * Une réponse vide ou en échec rend la requête, et un arrêt avant le moindre mot aussi : le texte reste.
     */
    private function keepsQuestion(AnswerContext $context): bool
    {
        return in_array($context->outcome, [AnswerOutcome::EmptyAnswer, AnswerOutcome::Failed, AnswerOutcome::StoppedBeforeText], true);
    }

    /**
     * « Réessayer » : repose la question qui précède une réponse en échec ou interrompue de cette conversation.
     * La question est relue dans la base (jamais envoyée par le navigateur) ; la saisie en cours n'est pas touchée.
     */
    public function retry(AskQuestion $askQuestion, DocumentReadiness $readiness, int $messageId, string $token = ''): void
    {
        $question = $this->questionBeforeFailedAnswer($messageId);
        $context = $this->answer($question, $token, $askQuestion, $readiness);

        // Le texte gardé après l'échec est cette même question : une fois traitée, on ne la laisse pas dans la saisie.
        if ($context !== null && $this->question === $question && ! $this->keepsQuestion($context)) {
            $this->question = '';
        }
    }

    private function answer(string $question, string $token, AskQuestion $askQuestion, DocumentReadiness $readiness): ?AnswerContext
    {
        $user = $this->user();
        $this->resetErrorBag();
        $this->needsCredits = false;

        if ($this->conversationId !== null) {
            // 404 si la conversation a disparu ou n'est plus celle du compte, avant tout effet.
            $this->conversation($this->conversationId);
        }

        $reason = $readiness->blockingReason($user);

        if ($reason !== null) {
            $this->addError('question', $reason->message());

            return null;
        }

        $lastMessageId = $this->latestMessageId();
        $this->stopToken = ChatStopSignal::isValidToken($token) ? $token : '';
        $this->queueAhead = null;
        $this->announcedStep = 0;
        $this->connection->prepareLongResponse($this->timeLimitSeconds());

        try {
            $events = $askQuestion->stream($user, $question, $this->onQueuePosition(...), $this->conversationId);
        } catch (Throwable $exception) {
            $this->refuse($exception);

            return null;
        }

        try {
            $context = $this->consume($events);
            $this->announceProblem($lastMessageId);

            return $context;
        } catch (Throwable $exception) {
            // La question est enregistrée : la réponse en échec, avec son message, est dans l'historique.
            $this->reportIfUnexpected($exception);
            $this->announceProblem($lastMessageId);

            return null;
        } finally {
            if ($this->stopToken !== '') {
                $this->stopSignal->clear($user, $this->stopToken);
            }
        }
    }

    /**
     * Lit les événements de la chaîne de réponse jusqu'au bout et les montre au fil de l'eau. Après chaque
     * événement encore à régler (donc avant que la réponse soit enregistrée), l'arrêt est vérifié.
     *
     * @param  Generator<int, AnswerEvent, mixed, AnswerContext>  $events
     */
    private function consume(Generator $events): AnswerContext
    {
        $writing = false;
        $finalText = '';
        $citedCount = 0;

        $this->announce(__('assistant.chat.live.started'));
        $this->showProgress(self::STEP_SEARCHING);

        foreach ($events as $event) {
            if ($event instanceof QuestionSaved) {
                $this->openConversation($event->conversationId);
            } elseif ($event instanceof StageReached) {
                $this->showProgress($event->stage === AnswerStage::Searching ? self::STEP_SEARCHING : self::STEP_READING);
            } elseif ($event instanceof SourcesFound) {
                $this->showProgress(self::STEP_READING);
            } elseif ($event instanceof TextDelta) {
                if (! $writing) {
                    $writing = true;
                    $this->queueAhead = null;
                    $this->showProgress(self::STEP_WRITING);
                }

                $finalText .= $event->text;
                $this->output->append($this, 'answer', e($event->text));
            } elseif ($event instanceof AnswerTextCorrected || $event instanceof NotFoundAnswered) {
                $finalText = $event->text;
                $this->output->replace($this, 'answer', e($event->text));
            } elseif ($event instanceof SourcesCited) {
                $citedCount = count($event->sources);
            }

            // Ces trois événements viennent APRÈS le règlement et l'enregistrement : rien à arrêter.
            $isSettled = $event instanceof AnswerTextCorrected || $event instanceof NotFoundAnswered || $event instanceof SourcesCited;

            if (! $isSettled && $this->stopRequested()) {
                $events->throw(new AnswerStopped);

                break;
            }
        }

        $this->announceResult($finalText, $citedCount);

        return $events->getReturn();
    }

    /**
     * Identifiant du dernier message de la conversation (0 si elle n'existe pas encore) : repère pour ne
     * reconnaître, après l'envoi, que la réponse écrite par CET envoi.
     */
    private function latestMessageId(): int
    {
        if ($this->conversationId === null) {
            return 0;
        }

        return (int) $this->conversation($this->conversationId)->messages()->max('id');
    }

    /**
     * Le fil n'est pas une région `aria-live` : une réponse échouée, interrompue ou arrêtée est annoncée ici,
     * avec son texte partiel et le message que l'historique affiche (jamais une cause technique).
     */
    private function announceProblem(int $afterMessageId): void
    {
        if ($this->conversationId === null) {
            return;
        }

        $answer = $this->conversation($this->conversationId)->messages()
            ->where('role', MessageRole::Assistant)
            ->where('id', '>', $afterMessageId)
            ->latest('id')
            ->first(['id', 'content', 'status', 'error_message']);

        $problem = match ($answer?->status) {
            MessageStatus::Failed => $answer->error_message ?? __('assistant.errors.unexpected'),
            MessageStatus::Interrupted => __('assistant.chat.interrupted'),
            MessageStatus::Stopped => __('assistant.chat.stopped'),
            default => null,
        };

        if ($answer !== null && $problem !== null) {
            $this->announce(trim(rtrim($answer->content).' '.$problem));
        }
    }

    /**
     * Annonce la réponse terminée aux lecteurs d'écran, puis le nombre de sources citées : le fil n'est plus une
     * région `aria-live`, donc le texte des extraits n'est jamais lu d'office.
     */
    private function announceResult(string $text, int $citedCount): void
    {
        $message = trim($text);

        if ($message === '') {
            return;
        }

        if ($citedCount > 0) {
            $message .= ' '.trans_choice('assistant.chat.live.sources_cited', $citedCount, ['count' => $citedCount]);
        }

        $this->announce($message);
    }

    /**
     * Rappel de la file d'attente (`1` = c'est le tour de cette question). Appelé à chaque tour d'attente :
     * c'est aussi le signe de vie envoyé au navigateur et à Apache pendant un silence qui peut durer 90 s,
     * et l'endroit où un arrêt demandé pendant l'attente libère la place.
     */
    private function onQueuePosition(int $position): void
    {
        $this->queueAhead = $position > 1 ? $position - 1 : null;
        $this->showProgress(self::STEP_READING);

        if ($this->stopRequested()) {
            throw new AnswerStopped;
        }
    }

    private function stopRequested(): bool
    {
        if ($this->connection->isAborted()) {
            return true;
        }

        return $this->stopToken !== '' && $this->stopSignal->isRequested($this->user(), $this->stopToken);
    }

    private function showProgress(int $step): void
    {
        $this->output->replace($this, 'progress', Blade::render(
            '<x-chat-progress :step="$step" :queue-ahead="$queueAhead" />',
            ['step' => $step, 'queueAhead' => $this->queueAhead],
        ));

        // Annoncé une fois par étape (pas à chaque tour d'attente dans la file) ; l'étape 1 l'est par « Réponse en cours ».
        if ($step !== self::STEP_SEARCHING && $step !== $this->announcedStep) {
            $this->announcedStep = $step;
            $this->announce(__('assistant.chat.live.steps.'.($step === self::STEP_READING ? 'reading' : 'writing')));
        }
    }

    private function announce(string $message): void
    {
        $this->output->replace($this, 'announce', e($message));
    }

    /**
     * Durée maximale de la requête (PHP-FPM la limite à 30 s par défaut) : attente dans la file, embedding,
     * modèle, et une marge pour l'enregistrement.
     */
    private function timeLimitSeconds(): int
    {
        return (int) config('ai.queue.max_wait_seconds')
            + (int) config('ai.llm.timeout')
            + (int) config('ai.embeddings.timeout')
            + self::TIME_LIMIT_MARGIN_SECONDS;
    }

    /**
     * La question qui précède une réponse en échec ou interrompue : cherchée dans LA conversation du
     * compte (404 sinon, comme pour tout identifiant venu du navigateur).
     */
    private function questionBeforeFailedAnswer(int $messageId): string
    {
        $conversation = $this->conversationId !== null ? $this->conversation($this->conversationId) : abort(404);

        // Seule la dernière réponse peut être relancée (c'est la seule que la page propose).
        $failed = $conversation->messages()
            ->whereKey($messageId)
            ->whereNotExists(fn ($newer) => $newer->from('messages as newer')
                ->whereColumn('newer.conversation_id', 'messages.conversation_id')
                ->whereColumn('newer.id', '>', 'messages.id'))
            ->where('role', MessageRole::Assistant)
            ->whereIn('status', [MessageStatus::Failed, MessageStatus::Interrupted])
            ->firstOrFail();

        return $conversation->messages()
            ->where('role', MessageRole::User)
            ->where('id', '<', $failed->id)
            ->latest('id')
            ->firstOrFail()
            ->content;
    }

    /**
     * La conversation créée par la première question devient celle de la page ; son adresse remplace
     * celle de l'accueil de l'assistant (sans recharger), pour qu'un rechargement la retrouve.
     */
    private function openConversation(int $conversationId): void
    {
        $isNew = $this->conversationId === null;
        $this->conversationId = $conversationId;

        if ($isNew) {
            $this->dispatch('conversation-opened', url: route('assistant.conversation', $conversationId));
        }
    }

    /**
     * Un refus d'avant l'enregistrement : le message va à côté de la saisie.
     */
    private function refuse(Throwable $exception): void
    {
        if ($exception instanceof ModelNotFoundException || $exception instanceof AuthorizationException) {
            throw $exception;
        }

        $this->reportIfUnexpected($exception);
        $this->needsCredits = $exception instanceof InsufficientCreditsException;
        $this->addError('question', AskQuestionErrorMessage::for($exception));
    }

    /**
     * Les refus prévus ne sont pas des anomalies ; le reste (et l'erreur d'une conversation disparue) est rapporté.
     */
    private function reportIfUnexpected(Throwable $exception): void
    {
        if ($exception instanceof ModelNotFoundException || $exception instanceof AuthorizationException) {
            throw $exception;
        }

        $expected = $exception instanceof ValidationException
            || $exception instanceof InsufficientCreditsException
            || $exception instanceof QuestionAlreadyInProgressException
            || $exception instanceof TooManyQuestionsException
            || $exception instanceof AiProviderException;

        if (! $expected) {
            report($exception);
        }
    }

    public function render(DocumentReadiness $readiness, MessageSourceReader $sourceReader, AnswerTextSegmenter $segmenter): View
    {
        $conversation = $this->conversationId !== null ? $this->conversation($this->conversationId) : null;

        $messages = $this->messagesOf($conversation);
        $hasOlderMessages = $messages->count() > self::MESSAGES_LIMIT;
        $visible = $hasOlderMessages ? $messages->slice(-self::MESSAGES_LIMIT)->values() : $messages;

        $sources = $sourceReader->forMessages($this->user(), $visible);

        return view('livewire.assistant.chat', [
            'messages' => $visible,
            'sources' => $sources,
            'answerSegments' => $this->answerSegments($visible, $sources, $segmenter),
            'hasOlderMessages' => $hasOlderMessages,
            'messageLimit' => self::MESSAGES_LIMIT,
            'blockingReason' => $readiness->blockingReason($this->user()),
            'maxCharacters' => (int) config('ai.questions.max_characters'),
            'examples' => $this->examples(),
            'retryableMessageId' => $this->retryableMessageId($visible),
        ]);
    }

    /**
     * « Réessayer » n'est proposé que sur la dernière réponse, si elle a échoué ou a été interrompue.
     *
     * @param  Collection<int, Message>  $messages
     */
    private function retryableMessageId(Collection $messages): ?int
    {
        $last = $messages->last();

        if ($last === null || $last->role !== MessageRole::Assistant) {
            return null;
        }

        return in_array($last->status, [MessageStatus::Failed, MessageStatus::Interrupted], true) ? $last->id : null;
    }

    /**
     * Le texte de chaque réponse découpé en texte simple et en citations à lier (seules les sources
     * affichées sous la réponse sont liées).
     *
     * @param  Collection<int, Message>  $messages
     * @param  array<int, MessageSourceSet>  $sources
     * @return array<int, list<AnswerSegment>>
     */
    private function answerSegments(Collection $messages, array $sources, AnswerTextSegmenter $segmenter): array
    {
        $segments = [];

        foreach ($messages as $message) {
            if ($message->role === MessageRole::Assistant) {
                $segments[$message->id] = $segmenter->segments($message->content, ($sources[$message->id] ?? null)?->citedNumbers() ?? []);
            }
        }

        return $segments;
    }

    /**
     * La conversation du compte connecté, chargée par sa relation puis autorisée : celle d'un autre
     * compte donne la même 404 qu'une conversation inexistante.
     */
    private function conversation(int $id): Conversation
    {
        if ($this->loadedConversation?->id === $id) {
            return $this->loadedConversation;
        }

        $user = $this->user();
        $conversation = $user->conversations()->findOrFail($id);
        Gate::forUser($user)->authorize('view', $conversation);

        return $this->loadedConversation = $conversation;
    }

    /**
     * Les derniers messages de la conversation, du plus ancien au plus récent (un de plus que la limite,
     * pour savoir s'il en reste d'anciens non affichés).
     *
     * @return Collection<int, Message>
     */
    private function messagesOf(?Conversation $conversation): Collection
    {
        if ($conversation === null) {
            return new Collection;
        }

        return $conversation->messages()
            ->latest('id')
            ->limit(self::MESSAGES_LIMIT + 1)
            ->get(['id', 'conversation_id', 'role', 'content', 'status', 'error_message', 'created_at'])
            ->reverse()
            ->values();
    }

    /**
     * @return list<string>
     */
    private function examples(): array
    {
        $examples = __('assistant.chat.examples');

        return is_array($examples) ? array_values(array_map('strval', $examples)) : [];
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
