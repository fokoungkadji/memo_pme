<?php

namespace App\Livewire\Assistant;

use App\Exceptions\ConversationAnswerInProgressException;
use App\Livewire\Concerns\LimitsAttempts;
use App\Models\Conversation;
use App\Models\User;
use App\Services\ConversationDeletionService;
use App\Support\Duration;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * Liste des conversations de l'assistant (docs/ai.md § 24) : panneau latéral sur grand écran, tiroir sur
 * mobile, avec « Nouvelle conversation », le renommage sur place et la suppression.
 *
 * - Une seule requête de lecture (`id`, `title`, `updated_at`), triée de la plus récente activité à la
 *   plus ancienne ; une ligne de plus que demandé indique s'il en reste (« Afficher plus »).
 * - Aucun identifiant n'est cru : chaque action recharge la conversation par la relation du compte
 *   (404 pour un autre compte, administrateur compris) puis la soumet à la `ConversationPolicy`.
 * - `rename()` et `delete()` rendent le message d'erreur à afficher (chaîne vide : réussi), pour que
 *   l'erreur reste dans la ligne ou la fenêtre concernée.
 * - Renommer ne change pas `updated_at` (la date est celle de la dernière activité) et n'écrit rien
 *   dans le journal. Supprimer écrit `conversation.deleted` (identifiant seulement).
 *
 * `$currentId` ne sert qu'à mettre la conversation ouverte en évidence et à rediriger après sa
 * suppression : une valeur falsifiée n'ouvre l'accès à rien.
 */
class ConversationList extends Component
{
    use LimitsAttempts;

    public const int PAGE_SIZE = 20;

    public const int MAX_LOADED = 400;

    public const int TITLE_MAX_CHARACTERS = 100;

    public const int ACTIONS_PER_MINUTE = 30;

    private const int ACTION_DECAY_SECONDS = 60;

    #[Reactive]
    public ?int $currentId = null;

    #[Locked]
    public int $limit = self::PAGE_SIZE;

    public function showMore(): void
    {
        $this->limit = min($this->limit + self::PAGE_SIZE, self::MAX_LOADED);
    }

    /**
     * Le chat l'appelle après chaque réponse : la conversation vient d'être créée ou remonte en tête.
     */
    #[On('conversation-updated')]
    public function refresh(): void
    {
        // Rien à faire : la requête de rendu suffit à relire la liste.
    }

    /**
     * Renomme une conversation du compte. Rend '' si le titre est enregistré, sinon le message d'erreur.
     */
    public function rename(int $id, string $title): string
    {
        $conversation = $this->ownConversation($id, 'update');
        $clean = $this->cleanTitle($title);

        if ($clean === '') {
            return __('assistant.history.title_required');
        }

        if (mb_strlen($clean) > self::TITLE_MAX_CHARACTERS) {
            return __('assistant.history.title_too_long', ['max' => self::TITLE_MAX_CHARACTERS]);
        }

        $blocked = $this->tooManyActions();

        if ($blocked !== null) {
            return $blocked;
        }

        // `updated_at` reste la date de la dernière activité : renommer ne remonte pas la conversation.
        $conversation->timestamps = false;
        $conversation->update(['title' => $clean]);

        return '';
    }

    /**
     * Supprime une conversation du compte. Rend '' si elle est supprimée, sinon le message d'erreur
     * (réponse en cours, trop d'actions). Supprimer la conversation ouverte ramène à une nouvelle conversation.
     */
    public function delete(int $id, ConversationDeletionService $deletion): string
    {
        $conversation = $this->ownConversation($id, 'delete');
        $blocked = $this->tooManyActions(count: false);

        if ($blocked !== null) {
            return $blocked;
        }

        try {
            $deletion->delete($this->user(), $conversation);
        } catch (ConversationAnswerInProgressException $exception) {
            return $exception->getMessage();
        }

        $this->hitActionLimit();

        if ($id === $this->currentId) {
            $this->redirectRoute('assistant');
        }

        return '';
    }

    public function render(): View
    {
        $rows = $this->user()->conversations()
            ->select(['id', 'title', 'updated_at'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($this->limit + 1)
            ->get();

        return view('livewire.assistant.conversation-list', [
            'conversations' => $rows->take($this->limit),
            'hasMore' => $rows->count() > $this->limit && $this->limit < self::MAX_LOADED,
            'titleMaxCharacters' => self::TITLE_MAX_CHARACTERS,
        ]);
    }

    /**
     * La conversation du compte connecté, chargée par sa relation puis autorisée : celle d'un autre
     * compte donne la même 404 qu'une conversation inexistante.
     */
    private function ownConversation(int $id, string $ability): Conversation
    {
        $user = $this->user();
        $conversation = $user->conversations()->findOrFail($id);
        Gate::forUser($user)->authorize($ability, $conversation);

        return $conversation;
    }

    /**
     * Titre sur une ligne : caractères de contrôle, invisibles et espaces (insécables compris) remplacés
     * par une seule espace. Le texte reste du texte : il n'est jamais écrit sans `{{ }}`.
     */
    private function cleanTitle(string $title): string
    {
        $clean = preg_replace('/[\p{C}\p{Z}]+/u', ' ', $title);

        return $clean === null ? '' : trim($clean);
    }

    /**
     * Compte une action de renommage ou de suppression ; rend le message de refus au-delà de la limite.
     */
    private function tooManyActions(bool $count = true): ?string
    {
        $blocked = $this->blockedLimit($this->actionLimits());

        if ($blocked !== null) {
            return __('auth.too_many_requests', ['delay' => Duration::format(RateLimiter::availableIn($blocked['key']))]);
        }

        if ($count) {
            $this->hitActionLimit();
        }

        return null;
    }

    private function hitActionLimit(): void
    {
        $this->hitLimits($this->actionLimits());
    }

    /**
     * @return list<array{key: string, max: int, decay: int}>
     */
    private function actionLimits(): array
    {
        return [[
            'key' => 'conversation-actions:'.$this->user()->id,
            'max' => self::ACTIONS_PER_MINUTE,
            'decay' => self::ACTION_DECAY_SECONDS,
        ]];
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
