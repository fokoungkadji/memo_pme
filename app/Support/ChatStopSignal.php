<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Drapeau « arrêter cette réponse » (docs/ai.md § 20).
 *
 * La réponse est diffusée par une requête Livewire qui reste ouverte : une seconde requête (la route
 * `assistant.stop`) ne peut pas l'atteindre autrement que par un état partagé. Le drapeau vit dans le
 * cache : il doit être commun à tous les processus PHP-FPM (`EnsureSafeProductionConfig` refuse le
 * cache `array` en production, `ChatStopSignalTest` le vérifie avec un vrai second processus).
 *
 * La clé porte l'identifiant du compte ET un jeton aléatoire tiré par la page à chaque envoi : le jeton
 * d'un autre compte n'arrête rien, et un jeton périmé n'arrête pas la réponse suivante.
 */
class ChatStopSignal
{
    public const int LIFETIME_SECONDS = 900;

    private const string KEY_PREFIX = 'chat-stop:';

    private const string TOKEN_PATTERN = '/\A[A-Za-z0-9]{16,64}\z/';

    public static function isValidToken(?string $token): bool
    {
        return is_string($token) && preg_match(self::TOKEN_PATTERN, $token) === 1;
    }

    public function request(User $user, string $token): void
    {
        if (! self::isValidToken($token)) {
            return;
        }

        Cache::put($this->key($user->id, $token), self::nowMilliseconds(), self::LIFETIME_SECONDS);
    }

    /**
     * Heure de la demande d'arrêt (millisecondes, horloge de Carbon), ou null si aucun arrêt n'est demandé.
     * Elle sert à savoir si l'arrêt a été demandé AVANT l'arrivée du premier morceau de texte.
     */
    public function requestedAtMilliseconds(User $user, string $token): ?int
    {
        if (! self::isValidToken($token)) {
            return null;
        }

        try {
            $requestedAt = Cache::get($this->key($user->id, $token));
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return $requestedAt === null ? null : (int) $requestedAt;
    }

    public static function nowMilliseconds(): int
    {
        return (int) now()->getPreciseTimestamp(3);
    }

    /**
     * Ne lève jamais : une panne de lecture du cache ne doit pas couper la réponse (au pire, le bouton
     * « Arrêter » ne prend pas effet).
     */
    public function isRequested(User $user, string $token): bool
    {
        if (! self::isValidToken($token)) {
            return false;
        }

        try {
            return Cache::has($this->key($user->id, $token));
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function clear(User $user, string $token): void
    {
        if (self::isValidToken($token)) {
            Cache::forget($this->key($user->id, $token));
        }
    }

    private function key(int $userId, string $token): string
    {
        return self::KEY_PREFIX.$userId.':'.$token;
    }
}
