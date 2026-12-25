<?php

namespace App\Livewire\Assistant;

use App\Ai\Exceptions\AiProviderException;
use App\Enums\AnswerOutcome;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Exceptions\TooManyQuestionsException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\AskQuestionErrorMessage;
use App\Services\Rag\Answering\DocumentReadiness;
use App\Services\Rag\Answering\Events\AnswerEvent;
use App\Services\Rag\Answering\Events\QuestionSaved;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/**
 * Page du chat de l'assistant : le fil d'une conversation et la zone de saisie (tâche 21.1).
 *
 * Tout passe par `AskQuestion` (validation, limite de débit, crédits, réservation, enregistrement) :
 * la page ne fait que lire ses événements. Le texte arrive d'un coup, une fois la réponse terminée ;
 * la tâche 21.2 branchera l'affichage en direct sur `consume()`, le seul endroit qui lit le flux.
 *
 * Rien n'y vient du navigateur sauf le texte de la question : la conversation est un identifiant
 * `#[Locked]`, rechargé à chaque requête par la relation de l'utilisateur (404 pour un autre compte,
 * administrateur compris) puis soumis à la `ConversationPolicy`.
 */
#[Layout('components.layouts.app')]
#[Title('Assistant')]
class Chat extends Component
{
    /** Nombre de messages chargés (les plus récents) ; la pagination de l'historique est la tâche 21.4. */
    public const int MESSAGES_LIMIT = 100;

    #[Locked]
    public ?int $conversationId = null;

    public string $question = '';

    /**
     * Le refus est une erreur de crédits : le message est suivi d'un lien vers la page Crédits.
     */
    #[Locked]
    public bool $needsCredits = false;

    private ?Conversation $loadedConversation = null;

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
     */
    public function send(AskQuestion $askQuestion, DocumentReadiness $readiness): void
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

            return;
        }

        try {
            $events = $askQuestion->stream($user, $this->question, null, $this->conversationId);
        } catch (Throwable $exception) {
            $this->refuse($exception);

            return;
        }

        try {
            $context = $this->consume($events);
        } catch (Throwable $exception) {
            // La question est enregistrée : la réponse en échec, avec son message, est dans l'historique.
            $this->reportIfUnexpected($exception);

            return;
        }

        // Une réponse vide ou en échec rend la requête : le texte reste à renvoyer.
        if (! in_array($context->outcome, [AnswerOutcome::EmptyAnswer, AnswerOutcome::Failed], true)) {
            $this->question = '';
        }
    }

    /**
     * Lit les événements de la chaîne de réponse jusqu'au bout. C'est ici que la tâche 21.2 affichera
     * le texte au fil de l'eau (`TextDelta`), les étapes et la position dans la file.
     *
     * @param  Generator<int, AnswerEvent, mixed, AnswerContext>  $events
     */
    private function consume(Generator $events): AnswerContext
    {
        foreach ($events as $event) {
            if ($event instanceof QuestionSaved) {
                $this->openConversation($event->conversationId);
            }
        }

        return $events->getReturn();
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

    public function render(DocumentReadiness $readiness): View
    {
        $conversation = $this->conversationId !== null ? $this->conversation($this->conversationId) : null;

        $messages = $this->messagesOf($conversation);
        $hasOlderMessages = $messages->count() > self::MESSAGES_LIMIT;

        return view('livewire.assistant.chat', [
            'messages' => $hasOlderMessages ? $messages->slice(-self::MESSAGES_LIMIT)->values() : $messages,
            'hasOlderMessages' => $hasOlderMessages,
            'messageLimit' => self::MESSAGES_LIMIT,
            'blockingReason' => $readiness->blockingReason($this->user()),
            'maxCharacters' => (int) config('ai.questions.max_characters'),
            'examples' => $this->examples(),
        ]);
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
