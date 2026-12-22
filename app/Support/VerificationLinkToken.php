<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Jeton d'envoi de l'email de validation : un seul est valable par compte.
 *
 * Laravel signe seulement l'identifiant, l'empreinte de l'email et l'expiration :
 * tous les liens envoyés restent donc valables jusqu'à leur expiration. Chaque envoi
 * génère ici un nouveau jeton, placé dans le lien signé (non modifiable sans casser
 * la signature) et gardé en cache : seul le lien du dernier email passe.
 * Si le cache est vidé, les liens déjà envoyés sont refusés et l'utilisateur
 * redemande un email : l'échec est sans danger.
 */
class VerificationLinkToken
{
    /** Nom du paramètre d'adresse qui porte le jeton. */
    public const QUERY_KEY = 'v';

    /** Marge gardée après l'expiration du lien, en minutes. */
    private const GRACE_MINUTES = 5;

    /**
     * Génère et mémorise un nouveau jeton, qui remplace l'ancien.
     */
    public function issue(User $user): string
    {
        $token = Str::random(32);

        Cache::put(
            $this->key($user),
            $token,
            now()->addMinutes((int) config('auth.verification.expire', 60) + self::GRACE_MINUTES),
        );

        return $token;
    }

    /**
     * Jeton actuellement valable pour ce compte, s'il y en a un.
     */
    public function current(User $user): ?string
    {
        $token = Cache::get($this->key($user));

        return is_string($token) ? $token : null;
    }

    /**
     * Vrai si `$candidate` est le jeton du dernier email envoyé à ce compte.
     */
    public function matches(User $user, mixed $candidate): bool
    {
        $current = $this->current($user);

        return $current !== null
            && is_string($candidate)
            && hash_equals($current, $candidate);
    }

    /**
     * Oublie le jeton (après une validation réussie).
     */
    public function forget(User $user): void
    {
        Cache::forget($this->key($user));
    }

    private function key(User $user): string
    {
        return 'email-verification-token:'.$user->getKey();
    }
}
