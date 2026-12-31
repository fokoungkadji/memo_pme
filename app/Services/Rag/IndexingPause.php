<?php

namespace App\Services\Rag;

use App\Ai\Queue\GenerationQueue;
use App\Enums\IndexingStatus;
use App\Models\Document;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Met l'indexation en pause pendant que le chat traite une question : les embeddings et la
 * génération se partagent les 4 vCPU de la VM, et une réponse de 28 s au repos dépassait les
 * 150 s pendant une indexation (mesure : docs/ai.md § 10 ; fonctionnement : § 12).
 *
 * Le job d'un lot demande `shouldPause()` avant d'appeler le modèle d'embeddings ; si oui, il se
 * remet en file après `delaySeconds()`, sans compter une erreur ni une tentative. Au-delà de
 * `ai.rag.index_pause.max_seconds`, le passage reprend quand même, jusqu'à sa fin : un chat très
 * utilisé ne bloque pas l'indexation pour toujours.
 *
 * L'instant du début de la pause est gardé en cache, par passage (`run`) : un `release()` rejoue
 * le message d'origine, une propriété du job ne survivrait pas. `isPaused()` ne lit que ce cache,
 * donc la page peut le demander à chaque `wire:poll` (la page affiche alors « Indexation en pause
 * pendant qu'une question est traitée »).
 */
class IndexingPause
{
    private const string KEY_PREFIX = 'rag:index-pause:';

    /** Un passage dure au plus une heure (retryUntil des jobs) : la clé ne survit pas plus longtemps. */
    private const int KEY_LIFETIME_SECONDS = 3600;

    public function __construct(private readonly IndexingTimer $timer) {}

    /**
     * Vrai si le lot doit attendre : une question est en cours ou en attente, et la pause maximale
     * n'est pas atteinte. Une panne de lecture de la file ne bloque jamais l'indexation.
     */
    public function shouldPause(string $run): bool
    {
        if (! (bool) config('ai.rag.index_pause.enabled')) {
            return false;
        }

        if (! $this->chatIsBusy() || ! $this->runIsCurrent($run)) {
            // Chat libre, ou passage remplacé / document supprimé : rien à attendre, le job s'arrêtera de lui-même.
            $this->clear($run);

            return false;
        }

        $since = $this->pausedSince($run);

        if ($since === null) {
            Cache::put(self::KEY_PREFIX.$run, now()->getTimestamp(), self::KEY_LIFETIME_SECONDS);
            // Le temps attendu fausserait la cadence mesurée : plus d'estimation pour ce passage.
            $this->timer->forget($run);
            $this->markAlive($run);

            return true;
        }

        // Pause maximale atteinte : la clé reste, les lots suivants du passage ne sont plus retardés.
        if ($this->hasReachedMaximum($since)) {
            return false;
        }

        $this->markAlive($run);

        return true;
    }

    /**
     * Vrai tant que le passage attend la fin d'une question du chat (donnée pour l'interface).
     */
    public function isPaused(string $run): bool
    {
        if (! (bool) config('ai.rag.index_pause.enabled')) {
            return false;
        }

        $since = $this->pausedSince($run);

        return $since !== null && ! $this->hasReachedMaximum($since);
    }

    public function delaySeconds(): int
    {
        return max(1, (int) config('ai.rag.index_pause.delay_seconds'));
    }

    /**
     * Efface l'état de pause du passage (fin, échec ou chat libre).
     */
    public function clear(string $run): void
    {
        Cache::forget(self::KEY_PREFIX.$run);
    }

    private function runIsCurrent(string $run): bool
    {
        return Document::query()
            ->where('indexing_run', $run)
            ->where('indexing_status', IndexingStatus::Processing->value)
            ->exists();
    }

    /**
     * Signe de vie du passage (`documents.updated_at`) : une pause n'écrit rien d'autre, et la
     * récupération automatique prendrait sinon un passage en pause pour un passage bloqué.
     */
    private function markAlive(string $run): void
    {
        Document::query()->where('indexing_run', $run)->touch();
    }

    private function chatIsBusy(): bool
    {
        try {
            $snapshot = GenerationQueue::fromConfig()->snapshot();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        return $snapshot['running'] + $snapshot['waiting'] > 0;
    }

    private function pausedSince(string $run): ?int
    {
        $since = Cache::get(self::KEY_PREFIX.$run);

        return is_int($since) ? $since : null;
    }

    private function hasReachedMaximum(int $since): bool
    {
        return now()->getTimestamp() - $since >= (int) config('ai.rag.index_pause.max_seconds');
    }
}
