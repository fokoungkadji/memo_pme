<?php

namespace App\Ai\Ollama;

use App\Ai\Exceptions\AiInvalidResponseException;
use App\Ai\Exceptions\AiNetworkException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Ai\Exceptions\AiTimeoutException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Psr7\Exception\TimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Transforme un échec d'Ollama en l'exception du bon cas. Utilisé par OllamaClient
 * seulement : c'est le client qui classe, les adaptateurs ne voient que des
 * AiProviderException déjà typées.
 */
final class OllamaErrorClassifier
{
    public const int PROVIDER_ERROR_MAX_LENGTH = 120;

    private const int ERROR_BODY_BYTES = 2048;

    /** Identifiants d'une adresse, jusqu'au dernier « @ » du mot (« http://utilisateur:motdepasse@hôte ») : retirés avant tout. */
    private const string URL_CREDENTIALS = '#\\b([a-z][a-z0-9+.-]*://)\\S*@#i';

    private const int CURL_COULDNT_CONNECT = 7;

    private const int CURL_TIMEOUT = 28;

    public function __construct(private readonly ?string $apiKey = null) {}

    /**
     * Échec avant toute réponse : connexion refusée, délai, DNS, SSL…
     * Guzzle 8 type ses exceptions ; le code cURL du message sert quand le type est
     * générique (ConnectException), le texte du message en dernier recours (flux PHP).
     */
    public function fromConnection(ConnectionException $exception): AiProviderException
    {
        $provider = OllamaClient::PROVIDER;
        $cause = $exception->getPrevious();
        $message = strtolower($exception->getMessage());
        $errno = preg_match('/cURL error (\d+)/', $exception->getMessage(), $matches) === 1 ? (int) $matches[1] : null;

        return match (true) {
            $cause instanceof ConnectTimeoutException => AiTimeoutException::connecting($provider, $exception),
            $cause instanceof NetworkTimeoutException, $cause instanceof ResponseTimeoutException => AiTimeoutException::waitingForResponse($provider, $exception),
            $errno === self::CURL_TIMEOUT && str_contains($message, 'connection timed out') => AiTimeoutException::connecting($provider, $exception),
            $errno === self::CURL_TIMEOUT => AiTimeoutException::waitingForResponse($provider, $exception),
            $errno === self::CURL_COULDNT_CONNECT, str_contains($message, 'refused') => AiProviderUnavailableException::connectionRefused($provider, $exception),
            default => AiNetworkException::failed($provider, $exception),
        };
    }

    /**
     * Échec pendant la lecture d'un flux déjà ouvert.
     */
    public function fromStream(Throwable $exception): AiProviderException
    {
        if ($exception instanceof AiProviderException) {
            return $exception;
        }

        if ($exception instanceof StreamDeadlineExceeded) {
            return AiTimeoutException::totalDurationExceeded(OllamaClient::PROVIDER);
        }

        if ($exception instanceof TimeoutException || $exception instanceof ResponseTimeoutException) {
            return AiTimeoutException::waitingForResponse(OllamaClient::PROVIDER, $exception);
        }

        return AiNetworkException::dropped(OllamaClient::PROVIDER, $exception);
    }

    /**
     * Réponse HTTP en erreur (le corps est lu, tronqué, puis fermé par l'appelant).
     */
    public function fromResponse(Response $response): AiProviderException
    {
        $provider = OllamaClient::PROVIDER;
        $status = $response->status();
        $providerError = $this->providerError($response);
        $retryAfter = $this->retryAfter($response);

        return match (true) {
            $status === 429 => AiQuotaExceededException::busy($provider, $status, $retryAfter, $providerError),
            $status === 503 && $this->isQueueFull($providerError) => AiQuotaExceededException::busy($provider, $status, $retryAfter, $providerError),
            $status >= 500 => AiProviderUnavailableException::serverError($provider, $status, $retryAfter, $providerError),
            $status === 404 => AiProviderUnavailableException::modelNotFound($provider, $providerError),
            default => AiProviderUnavailableException::rejected($provider, $status, $providerError),
        };
    }

    /**
     * Champ « error » d'une réponse 200 ou d'une ligne du flux.
     *
     * @param  array<string, mixed>  $data
     */
    public function fromErrorField(array $data): AiProviderException
    {
        $error = $data['error'] ?? null;

        return AiProviderUnavailableException::reportedError(
            OllamaClient::PROVIDER,
            is_string($error) ? $this->cleanProviderError($error) : null,
        );
    }

    public function unreadable(): AiInvalidResponseException
    {
        return AiInvalidResponseException::unreadable(OllamaClient::PROVIDER);
    }

    /**
     * Texte du champ « error » du corps JSON, nettoyé. Un corps qui n'est pas du JSON
     * (page HTML d'un proxy…) n'est jamais repris.
     */
    private function providerError(Response $response): ?string
    {
        $body = $response->toPsrResponse()->getBody();
        $json = $body->eof() ? '' : $body->read(self::ERROR_BODY_BYTES);
        $data = json_decode($json, true);
        $error = is_array($data) ? ($data['error'] ?? null) : null;

        return is_string($error) ? $this->cleanProviderError($error) : null;
    }

    private function cleanProviderError(string $error): ?string
    {
        if ($this->apiKey !== null) {
            $error = str_replace($this->apiKey, '***', $error);
        }

        $error = preg_replace(self::URL_CREDENTIALS, '$1', $error) ?? '';

        $error = preg_replace('/[^\p{L}\p{N} .,:;\'"_\/()-]+/u', ' ', $error) ?? '';
        $error = trim((string) preg_replace('/\s+/u', ' ', $error));

        return $error === '' ? null : mb_substr($error, 0, self::PROVIDER_ERROR_MAX_LENGTH);
    }

    private function isQueueFull(?string $providerError): bool
    {
        return $providerError !== null && (str_contains($providerError, 'busy') || str_contains($providerError, 'pending requests'));
    }

    private function retryAfter(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        return ctype_digit($header) ? (int) $header : null;
    }
}
