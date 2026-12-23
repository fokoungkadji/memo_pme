<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\ApiAbility;
use App\Enums\ApiTokenLifetime;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use LogicException;

/**
 * Jetons personnels de l'API REST d'un utilisateur (section « Accès API » du profil).
 *
 * Sanctum ne garde que l'empreinte SHA-256 du jeton : le jeton en clair n'existe qu'une
 * fois, dans le NewAccessToken retourné par create(), et n'est jamais journalisé.
 * Toute recherche part de `$user->tokens()` : un utilisateur n'atteint jamais le
 * jeton d'un autre.
 */
class ApiTokenService
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function hasReachedLimit(User $user): bool
    {
        return $user->tokens()->count() >= $this->maxTokens();
    }

    public function maxTokens(): int
    {
        return (int) config('api.max_tokens_per_user');
    }

    /**
     * @param  list<ApiAbility>  $abilities
     *
     * @throws LogicException si le nombre maximal de jetons est atteint (à vérifier avant l'appel)
     */
    public function create(User $user, string $name, array $abilities, ApiTokenLifetime $lifetime): NewAccessToken
    {
        if ($this->hasReachedLimit($user)) {
            throw new LogicException('Nombre maximal de jetons atteint.');
        }

        $values = array_values(array_unique(array_map(fn (ApiAbility $ability): string => $ability->value, $abilities)));
        $token = $user->createToken($name, $values, $lifetime->expiresAt());

        $this->activityLogger->record(ActivityAction::ApiTokenCreated, $user);

        return $token;
    }

    /**
     * Révoque (supprime) un jeton de l'utilisateur et retourne son nom (message de confirmation).
     *
     * @throws ModelNotFoundException si le jeton n'est pas le sien
     */
    public function revoke(User $user, int $tokenId): string
    {
        $token = $user->tokens()->whereKey($tokenId)->firstOrFail();
        $token->delete();

        $this->activityLogger->record(ActivityAction::ApiTokenRevoked, $user);

        return (string) $token->name;
    }

    /**
     * Révoque tous les jetons de l'utilisateur : à appeler quand il choisit un NOUVEAU mot
     * de passe (page Profil, mot de passe oublié). Pas depuis le modèle : Laravel réécrit
     * aussi le hash du même mot de passe (`logoutOtherDevices()` au changement d'email,
     * rehash à la connexion), ce qui ne doit pas couper les scripts de l'utilisateur.
     *
     * Une ligne `api_token.revoked` par jeton, comme une révocation à la main ; retourne
     * le nombre de jetons révoqués (message affiché à l'utilisateur).
     */
    public function revokeAll(User $user): int
    {
        $revoked = $user->tokens()->delete();

        for ($line = 0; $line < $revoked; $line++) {
            $this->activityLogger->record(ActivityAction::ApiTokenRevoked, $user);
        }

        return $revoked;
    }

    /**
     * Jetons de l'utilisateur, les plus récents d'abord, sans la colonne `token` (empreinte).
     *
     * @return Collection<int, PersonalAccessToken>
     */
    public function tokensOf(User $user): Collection
    {
        /** @var Collection<int, PersonalAccessToken> $tokens */
        $tokens = $user->tokens()
            ->select(['id', 'tokenable_type', 'tokenable_id', 'name', 'abilities', 'last_used_at', 'expires_at', 'created_at'])
            ->latest()
            ->orderByDesc('id')
            ->get();

        return $tokens;
    }
}
