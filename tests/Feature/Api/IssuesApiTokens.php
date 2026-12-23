<?php

namespace Tests\Feature\Api;

use App\Enums\ApiAbility;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Jetons personnels de test, créés comme le fait la page Profil.
 */
trait IssuesApiTokens
{
    /**
     * @param  list<ApiAbility>|null  $abilities  null : tous les droits
     */
    protected function tokenFor(User $user, ?array $abilities = null, ?Carbon $expiresAt = null): string
    {
        $values = array_map(fn (ApiAbility $ability): string => $ability->value, $abilities ?? ApiAbility::cases());

        return $user->createToken('Test', $values, $expiresAt)->plainTextToken;
    }

    /**
     * Toutes les routes de l'API, avec le droit que chacune exige (null : aucun droit).
     *
     * @return array<string, array{string, string, ?ApiAbility}>
     */
    public static function apiRoutes(): array
    {
        return [
            'liste des documents' => ['GET', '/api/v1/documents', ApiAbility::DocumentsRead],
            'détail d’un document' => ['GET', '/api/v1/documents/1', ApiAbility::DocumentsRead],
            'dépôt d’un document' => ['POST', '/api/v1/documents', ApiAbility::DocumentsWrite],
            'suppression d’un document' => ['DELETE', '/api/v1/documents/1', ApiAbility::DocumentsWrite],
            'historique IA' => ['GET', '/api/v1/ai/history', ApiAbility::AiRead],
            'mon compte' => ['GET', '/api/v1/me', null],
        ];
    }
}
