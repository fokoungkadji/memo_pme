<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AccountResource;
use Illuminate\Http\Request;

/**
 * GET /api/v1/me : nom, email et solde de requêtes du propriétaire du jeton.
 */
class MeController extends Controller
{
    public function __invoke(Request $request): AccountResource
    {
        return new AccountResource($request->user());
    }
}
