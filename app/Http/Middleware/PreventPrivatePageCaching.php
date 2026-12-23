<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PreventPrivatePageCaching
{
    /**
     * Les pages d'un compte connecté ne doivent jamais être gardées par le navigateur : avec
     * `no-cache, private` (valeur par défaut de Laravel), le bouton Retour réaffiche la page
     * après la déconnexion. `no-store` l'interdit (cache d'historique et cache de retour inclus).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, private, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');

        return $response;
    }
}
