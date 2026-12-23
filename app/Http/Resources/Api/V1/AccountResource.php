<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use App\Services\CreditService;
use Illuminate\Http\Request;

/**
 * Compte du propriétaire du jeton (GET /api/v1/me) : identité et solde de requêtes IA.
 * Jamais le rôle, l'état du compte, le thème ni aucun champ d'authentification.
 *
 * @mixin User
 */
class AccountResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $balance = app(CreditService::class)->balance($user);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toIso8601ZuluString(),
            'created_at' => $user->created_at?->toIso8601ZuluString(),
            'credits' => [
                'free_requests' => $balance->freeRequests,
                'subscription_requests' => $balance->subscriptionRequests,
                'purchased' => $balance->credits,
                'total' => $balance->total(),
                'subscription_ends_at' => $balance->subscriptionEndsAt?->toIso8601ZuluString(),
            ],
        ];
    }
}
