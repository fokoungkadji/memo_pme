<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PaginatedRequest;
use App\Http\Resources\Api\V1\AiRequestResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * GET /api/v1/ai/history : les requêtes IA du propriétaire du jeton, les plus récentes
 * d'abord. Vide tant que l'assistant (tâche 20) n'enregistre rien.
 */
class AiHistoryController extends Controller
{
    public function __invoke(PaginatedRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $requests = $user->aiRequests()
            ->latest()
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return AiRequestResource::collection($requests);
    }
}
