<?php

namespace App\Services\Rag;

use Illuminate\Support\Facades\Cache;

/**
 * Début des calculs d'embeddings d'un passage d'indexation, gardé en cache (pas de colonne).
 *
 * Il ne sert qu'à estimer le temps restant : s'il manque (cache vidé, passage ancien), la page
 * n'affiche pas d'estimation. Une pause du chat l'efface, car le temps attendu fausserait la cadence.
 */
class IndexingTimer
{
    private const string KEY_PREFIX = 'rag:index-started:';

    /** Un passage dure au plus une heure (retryUntil des jobs). */
    private const int LIFETIME_SECONDS = 3600;

    public function markStarted(string $run): void
    {
        Cache::put(self::KEY_PREFIX.$run, now()->getTimestamp(), self::LIFETIME_SECONDS);
    }

    public function startedAt(string $run): ?int
    {
        $startedAt = Cache::get(self::KEY_PREFIX.$run);

        return is_int($startedAt) ? $startedAt : null;
    }

    public function forget(string $run): void
    {
        Cache::forget(self::KEY_PREFIX.$run);
    }
}
