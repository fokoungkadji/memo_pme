<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * API REST : limite par IP, AVANT l'authentification (`config('api.requests_per_minute_per_ip')`).
 * Sans elle, n'importe qui pourrait essayer des jetons au hasard sans limite.
 *
 * Ce n'est pas un `throttle:` : Laravel trie les middlewares par priorité et place
 * toujours `ThrottleRequests` (et ses sous-classes) après l'authentification ; une
 * requête au jeton faux, refusée par `auth:sanctum`, ne serait jamais comptée.
 * bootstrap/app.php place cette classe avant l'authentification dans la liste des priorités.
 */
class LimitApiRequestsByIp
{
    private const DECAY_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $key = 'api-ip|'.$request->ip();
        $max = (int) config('api.requests_per_minute_per_ip');

        if (RateLimiter::tooManyAttempts($key, $max)) {
            throw new ThrottleRequestsException(headers: [
                'Retry-After' => RateLimiter::availableIn($key),
                'X-RateLimit-Limit' => $max,
                'X-RateLimit-Remaining' => 0,
            ]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        return $next($request);
    }
}
