<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réponse d'erreur de l'API REST, au format unique documenté dans docs/api.md :
 * `{"message": "…", "code": "…"}`, plus `errors` (par champ) pour une erreur 422.
 *
 * Le message vient toujours de `lang/fr/api.php` : jamais le texte d'une exception,
 * qui pourrait contenir un nom de classe, une requête SQL ou un chemin du serveur.
 */
final class ApiErrorResponse
{
    /**
     * @param  array<string, string|int>  $headers
     * @param  array<string, list<string>>|null  $errors
     * @param  array<string, string>  $replace
     */
    public static function make(int $status, string $code, array $headers = [], ?array $errors = null, array $replace = []): JsonResponse
    {
        $body = [
            'message' => __('api.errors.'.$code, $replace),
            'code' => $code,
        ];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return new JsonResponse($body, $status, $headers);
    }

    /**
     * 429 `upload_limit` : trop de dépôts de documents dans l'heure (site et API confondus).
     */
    public static function uploadLimitReached(string $limiterKey): JsonResponse
    {
        $seconds = RateLimiter::availableIn($limiterKey);

        return self::make(Response::HTTP_TOO_MANY_REQUESTS, 'upload_limit', ['Retry-After' => $seconds], replace: [
            'delay' => Duration::format($seconds),
        ]);
    }
}
