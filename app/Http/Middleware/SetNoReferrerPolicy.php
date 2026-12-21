<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetNoReferrerPolicy
{
    /**
     * Empêche le navigateur d'envoyer l'adresse de la page (qui contient un jeton
     * secret) dans l'en-tête Referer vers un autre site.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
