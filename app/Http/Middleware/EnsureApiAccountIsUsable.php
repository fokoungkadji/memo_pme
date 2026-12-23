<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ApiErrorResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API REST : refuse un compte désactivé ou dont l'email n'est pas validé (403),
 * même avec un jeton encore valable. À placer après `auth:sanctum`.
 *
 * Le pendant web (`active`, `verified`) déconnecte une session ou redirige : rien
 * de cela n'a de sens pour un jeton.
 */
class EnsureApiAccountIsUsable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->is_active) {
            return ApiErrorResponse::make(Response::HTTP_FORBIDDEN, 'account_inactive');
        }

        if (! $user->hasVerifiedEmail()) {
            return ApiErrorResponse::make(Response::HTTP_FORBIDDEN, 'email_not_verified');
        }

        return $next($request);
    }
}
