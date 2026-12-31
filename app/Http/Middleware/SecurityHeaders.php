<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pose les en-têtes de sécurité HTTP sur toutes les réponses (pages, erreurs,
 * requêtes Livewire).
 *
 * La CSP n'autorise que les scripts et styles servis par l'application et ceux
 * qui portent le nonce de la requête (Vite et Livewire le reprennent tout seuls) :
 * un script injecté par une faille XSS ne s'exécute pas. Alpine tourne dans sa
 * version compatible CSP (`livewire.csp_safe`), sans `unsafe-eval`. Détail : docs/security.md § 8.
 */
class SecurityHeaders
{
    /**
     * Durée du HSTS : un jour pour commencer (voir docs/security.md pour l'allonger).
     */
    public const int HSTS_MAX_AGE_SECONDS = 86400;

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($nonce));
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Une route peut demander une politique plus stricte (no-referrer sur la réinitialisation du mot de passe).
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        if (app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.self::HSTS_MAX_AGE_SECONDS);
        }

        // Une réponse en direct (wire:stream) a déjà envoyé ses en-têtes : les modifier lèverait une erreur.
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        [$devServer, $devSocket] = $this->viteDevServer();

        return implode('; ', [
            "default-src 'self'",
            trim("script-src 'self' 'nonce-{$nonce}' {$devServer}"),
            trim("style-src 'self' 'nonce-{$nonce}' {$devServer}"),
            "img-src 'self' data:",
            trim("font-src 'self' {$devServer}"),
            trim("connect-src 'self' {$devServer} {$devSocket}"),
            "form-action 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);
    }

    /**
     * Adresse du serveur Vite quand `npm run dev` tourne (fichier public/hot), pour
     * le développement seulement : en production, le fichier n'existe pas.
     *
     * @return array{0: string, 1: string}
     */
    private function viteDevServer(): array
    {
        $hotFile = Vite::hotFile();

        if (! is_file($hotFile)) {
            return ['', ''];
        }

        $url = rtrim(trim((string) file_get_contents($hotFile)), '/');

        return [$url, (string) preg_replace('#^http#', 'ws', $url)];
    }
}
