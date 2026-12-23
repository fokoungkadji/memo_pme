<?php

namespace App\Exceptions;

use App\Support\ApiErrorResponse;
use App\Support\Duration;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Rendu de toutes les erreurs des adresses `api/*` au format de l'API (ApiErrorResponse).
 *
 * Aucune trace, aucun message d'exception, même avec `APP_DEBUG=true` : en mode debug,
 * Laravel afficherait la trace, et même sans debug il renverrait le message d'une
 * 404 (« No query results for model [App\Models\Document] »). Le rapport de l'erreur
 * (journal du serveur) n'est pas concerné : il a lieu avant, comme pour le site.
 *
 * Reçoit l'exception déjà préparée par Laravel : un modèle introuvable est devenu une
 * 404, un refus d'autorisation (droit de jeton compris) une 403.
 */
class ApiExceptionRenderer
{
    public function __invoke(Throwable $exception, Request $request): ?Response
    {
        // Une exception qui porte déjà sa réponse (levée par un middleware, par exemple) la
        // garde : Laravel la rend lui-même, après les callbacks comme celui-ci.
        if (! $request->is('api/*') || $exception instanceof HttpResponseException) {
            return null;
        }

        if ($exception instanceof AuthenticationException) {
            return ApiErrorResponse::make(Response::HTTP_UNAUTHORIZED, 'unauthenticated');
        }

        if ($exception instanceof ValidationException) {
            return ApiErrorResponse::make(Response::HTTP_UNPROCESSABLE_ENTITY, 'validation_failed', errors: $exception->errors());
        }

        if ($exception instanceof HttpExceptionInterface) {
            return $this->renderHttpException($exception);
        }

        return ApiErrorResponse::make(Response::HTTP_INTERNAL_SERVER_ERROR, 'server_error');
    }

    private function renderHttpException(HttpExceptionInterface $exception): Response
    {
        $status = $exception->getStatusCode();
        $headers = $this->safeHeaders($exception->getHeaders());

        return match ($status) {
            Response::HTTP_FORBIDDEN => $this->renderForbidden($exception),
            Response::HTTP_NOT_FOUND => ApiErrorResponse::make($status, 'not_found'),
            Response::HTTP_METHOD_NOT_ALLOWED => ApiErrorResponse::make($status, 'method_not_allowed', $headers),
            Response::HTTP_REQUEST_ENTITY_TOO_LARGE => ApiErrorResponse::make($status, 'payload_too_large', replace: [
                'max' => (string) round((int) config('documents.max_size_kb') / 1024, 1),
            ]),
            Response::HTTP_TOO_MANY_REQUESTS => ApiErrorResponse::make($status, 'too_many_requests', $headers, replace: [
                'delay' => Duration::format((int) ($headers['Retry-After'] ?? 60)),
            ]),
            Response::HTTP_SERVICE_UNAVAILABLE => ApiErrorResponse::make($status, 'service_unavailable', $headers),
            default => ApiErrorResponse::make($status >= 500 ? Response::HTTP_INTERNAL_SERVER_ERROR : $status, $status >= 500 ? 'server_error' : 'http_error'),
        };
    }

    private function renderForbidden(HttpExceptionInterface $exception): Response
    {
        $previous = $exception->getPrevious();

        if ($previous instanceof MissingAbilityException) {
            /** @var list<string> $abilities */
            $abilities = $previous->abilities();

            return ApiErrorResponse::make(Response::HTTP_FORBIDDEN, 'missing_ability', replace: [
                'abilities' => implode(', ', $abilities),
            ]);
        }

        return ApiErrorResponse::make(Response::HTTP_FORBIDDEN, 'forbidden');
    }

    /**
     * En-têtes utiles au client (limite de débit, méthodes permises), rien d'autre.
     *
     * @param  array<string, mixed>  $headers
     * @return array<string, string|int>
     */
    private function safeHeaders(array $headers): array
    {
        $kept = ['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'Allow'];

        /** @var array<string, string|int> $safe */
        $safe = array_intersect_key($headers, array_flip($kept));

        return $safe;
    }
}
