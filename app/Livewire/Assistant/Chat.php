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
use App\Services\Rag\Answering\CitedSource;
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
use App\Support\BalanceSummary;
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
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Page du chat de l'assistant : le fil d'une conversation, la zone de saisie et la réponse en direct
 * (docs/ai.md § 20).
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
    /** Nombre de messages montrés à l'ouverture (les plus récents), et ajoutés à chaque « messages précédents ». */
    public const int MESSAGES_PAGE = 40;

    /** Plafond de messages montrés en même temps : au-delà, l'historique plus ancien n'est plus chargé. */
    public const int MESSAGES_MAX = 400;

    /** Clics sur « Afficher les messages précédents » par minute et par compte. */
    private const int OLDER_PER_MINUTE = 30;

    /** Étapes de l'indicateur de la réponse en direct. */
    private const int STEP_SEARCHING = 1;

    private const int STEP_READING = 2;

    private const int STEP_WRITING = 3;

    /** Marge ajoutée à l'attente de la file, au modèle et à l'embedding pour la durée maximale de la requête. */
    private const int TIME_LIMIT_MARGIN_SECONDS = 120;

    #[Locked]
    public ?int $conversationId = null;

    /**
     * Identifiant du plus ancien message demandé par « Afficher les messages précédents » (null : les
     * derniers seulement). Un repère, pas une quantité : les messages ajoutés ensuite ne font pas
     * disparaître les anciens de l'écran. Verrouillé : seul `loadOlder()` le change, d'après la base.
     */
    #[Locked]
    public ?int $messagesFromId = null;

    public string $question = '';

    /**
     * Le refus est une erreur de crédits : le message est suivi d'un lien vers la page « Requêtes et achats ».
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

            // Le solde de la barre latérale a changé (requête consommée ou rendue) : le navigateur le met à jour.
            // Une panne de lecture ne doit jamais faire échouer une réponse déjà enregistrée.
            try {
                $this->dispatch('balance-updated', lines: BalanceSummary::lines($user->fresh()));
            } catch (Throwable $exception) {
                report($exception);
            }

            // La conversation vient d'être créée ou remonte en tête de la liste (docs/ai.md § 24).
            if ($this->conversationId !== null) {
                $this->dispatch('conversation-updated');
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
        $citedNumbers = [];
        $isNotFound = false;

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
                    // Arrêt demandé avant l'arrivée de ce premier morceau : l'utilisateur n'a rien vu, rien n'est montré.
                    if ($this->stopRequestedBefore(ChatStopSignal::nowMilliseconds())) {
                        $events->throw(new AnswerStopped(beforeFirstText: true));

                        break;
                    }

                    $writing = true;
                    $this->queueAhead = null;
                    $this->showProgress(self::STEP_WRITING);
                }

                $finalText .= $event->text;
                $this->output->append($this, 'answer', e($event->text));
            } elseif ($event instanceof AnswerTextCorrected || $event instanceof NotFoundAnswered) {
                $finalText = $event->text;
                $isNotFound = $isNotFound || $event instanceof NotFoundAnswered;
                $this->output->replace($this, 'answer', e($event->text));
            } elseif ($event instanceof SourcesCited) {
                $citedNumbers = array_map(static fn (CitedSource $source): int => $source->number, $event->sources);
            }

            // Ces trois événements viennent APRÈS le règlement et l'enregistrement : rien à arrêter.
            $isSettled = $event instanceof AnswerTextCorrected || $event instanceof NotFoundAnswered || $event instanceof SourcesCited;

            if (! $isSettled && $this->stopRequested()) {
                $events->throw(new AnswerStopped);

                break;
            }
        }

        // « Introuvable » est annoncé une seule fois, avec le décompte, par `announceProblem()`.
        if (! $isNotFound) {
            $this->announceResult($finalText, $citedNumbers);
        }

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
            MessageStatus::NotFound => '',
            default => null,
        };

        if ($answer !== null && $problem !== null) {
            $cited = $answer->sources()->where('cited', true)->orderBy('citation_number')->pluck('citation_number')->all();
            $text = $this->withDisplayNumbers(rtrim($answer->content), array_values(array_map(intval(...), $cited)));
            $this->announce(implode(' ', array_filter([$text, $problem, $answer->refundNotice()], filled(...))));
        }
    }

    /**
     * Annonce la réponse terminée aux lecteurs d'écran, puis le nombre de sources citées : le fil n'est plus une
     * région `aria-live`, donc le texte des extraits n'est jamais lu d'office.
     *
     * @param  list<int>  $citedNumbers  Numéros de citation, dans l'ordre.
     */
    private function announceResult(string $text, array $citedNumbers): void
    {
        $citedCount = count($citedNumbers);
        $message = $this->withDisplayNumbers(trim($text), $citedNumbers);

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

    /**
     * Vrai si la page est fermée, ou si « Arrêter » a été demandé à cette heure (millisecondes) ou avant.
     */
    private function stopRequestedBefore(int $arrivedAtMilliseconds): bool
    {
        if ($this->connection->isAborted()) {
            return true;
        }

        if ($this->stopToken === '') {
            return false;
        }

        $requestedAt = $this->stopSignal->requestedAtMilliseconds($this->user(), $this->stopToken);

        return $requestedAt !== null && $requestedAt <= $arrivedAtMilliseconds;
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

    /**
     * Les mêmes numéros que dans le fil : les sources citées sont lues « 1, 2, 3 ».
     *
     * @param  list<int>  $citedNumbers
     */
    private function withDisplayNumbers(string $text, array $citedNumbers): string
    {
        $displayNumbers = [];

        foreach ($citedNumbers as $index => $number) {
            $displayNumbers[$number] = $index + 1;
        }

        $segments = app(AnswerTextSegmenter::class)->segments($text, $citedNumbers, $displayNumbers);

        return implode('', array_column($segments, 'text'));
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

        [$visible, $hasOlderMessages] = $this->messageWindow($conversation);

        $sources = $sourceReader->forMessages($this->user(), $visible);

        return view('livewire.assistant.chat', [
            'messages' => $visible,
            'sources' => $sources,
            'answerSegments' => $this->answerSegments($visible, $sources, $segmenter),
            'hasOlderMessages' => $hasOlderMessages,
            'canLoadOlder' => $hasOlderMessages && $visible->count() < self::MESSAGES_MAX,
            'shownCount' => $visible->count(),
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
                $set = $sources[$message->id] ?? null;
                $segments[$message->id] = $segmenter->segments($message->content, $set?->citedNumbers() ?? [], $set?->displayNumbers() ?? []);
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
     * « Afficher les messages précédents » : ajoute une page de messages plus anciens (dans la limite de
     * `MESSAGES_MAX`) et rend leur nombre. La position de lecture est gardée par le navigateur.
     */
    public function loadOlder(): int
    {
        if ($this->conversationId === null) {
            return 0;
        }

        if (RateLimiter::tooManyAttempts($key = 'chat-older:'.Auth::id(), self::OLDER_PER_MINUTE)) {
            return 0;
        }

        RateLimiter::hit($key, 60);

        $conversation = $this->conversation($this->conversationId);
        [$shown] = $this->messageWindow($conversation);
        $firstShownId = $shown->first()?->id;
        $room = self::MESSAGES_MAX - $shown->count();

        if ($firstShownId === null || $room <= 0) {
            return 0;
        }

        $olderIds = $conversation->messages()
            ->where('id', '<', $firstShownId)
            ->orderByDesc('id')
            ->limit(min(self::MESSAGES_PAGE, $room))
            ->pluck('id');

        if ($olderIds->isEmpty()) {
            return 0;
        }

        $this->messagesFromId = (int) $olderIds->last();

        return $olderIds->count();
    }

    /**
     * Les messages montrés, du plus ancien au plus récent, et s'il en existe de plus anciens non montrés.
     * Sans repère : les `MESSAGES_PAGE` derniers (un de plus est lu pour savoir s'il en reste). Avec le repère
     * de `loadOlder()` : tout depuis lui.
     *
     * @return array{0: Collection<int, Message>, 1: bool}
     */
    private function messageWindow(?Conversation $conversation): array
    {
        if ($conversation === null) {
            return [new Collection, false];
        }

        $columns = ['id', 'conversation_id', 'role', 'content', 'status', 'error_message', 'created_at'];

        if ($this->messagesFromId !== null) {
            $messages = $conversation->messages()->where('id', '>=', $this->messagesFromId)
                ->latest('id')->limit(self::MESSAGES_MAX)->get($columns)->reverse()->values();
            $firstId = $messages->first()?->id;

            return [$messages, $firstId !== null && $conversation->messages()->where('id', '<', $firstId)->exists()];
        }

        $latest = $conversation->messages()->latest('id')->limit(self::MESSAGES_PAGE + 1)->get($columns)->reverse()->values();
        $hasOlder = $latest->count() > self::MESSAGES_PAGE;

        return [$hasOlder ? $latest->slice(-self::MESSAGES_PAGE)->values() : $latest, $hasOlder];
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
