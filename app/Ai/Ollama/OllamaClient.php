<?php

namespace App\Ai\Ollama;

use App\Ai\Exceptions\AiProviderException;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Seul endroit qui parle HTTP au serveur Ollama (API native : /api/chat,
 * /api/embed) et qui traduit ses échecs en AiProviderException, une sous-classe par
 * cas (OllamaErrorClassifier).
 */
final class OllamaClient
{
    public const string PROVIDER = 'ollama';

    private const int MICROSECONDS_PER_MILLISECOND = 1000;

    /** Appels faits par le dernier envoi réussi : les erreurs qui suivent (flux, champ « error ») le reprennent. */
    private int $lastAttempts = 1;

    public function __construct(
        private readonly string $section,
        private readonly string $model,
        private readonly RetryPolicy $retryPolicy,
        private readonly OllamaCircuitBreaker $circuit,
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly int $connectTimeoutSeconds,
        private readonly int $timeoutSeconds,
        private readonly OllamaErrorClassifier $classifier = new OllamaErrorClassifier,
    ) {}

    /**
     * Réglages d'une section de config/ai.php : « llm » ou « embeddings ».
     */
    public static function fromConfig(string $section): self
    {
        $apiKey = trim((string) config("ai.{$section}.key"));

        return new self(
            section: $section,
            model: (string) config("ai.{$section}.model"),
            retryPolicy: RetryPolicy::fromConfig($section),
            circuit: OllamaCircuitBreaker::fromConfig($section),
            baseUrl: rtrim((string) config("ai.{$section}.url"), '/'),
            apiKey: $apiKey === '' ? null : $apiKey,
            connectTimeoutSeconds: (int) config("ai.{$section}.connect_timeout"),
            timeoutSeconds: (int) config("ai.{$section}.timeout"),
            classifier: new OllamaErrorClassifier($apiKey === '' ? null : $apiKey),
        );
    }

    /**
     * Réponse complète, décodée.
     *
     * @param  array<string, mixed>  $payload
     * @param  string  $operation  « chat » ou « embed » : nom écrit dans le journal des nouvelles tentatives.
     * @return array<string, mixed>
     */
    public function postJson(string $path, array $payload, string $operation = 'chat'): array
    {
        $response = $this->send($this->request(), $path, $payload, $operation);

        $data = NdjsonReader::decode($response->body(), self::PROVIDER);

        if (array_key_exists('error', $data)) {
            throw $this->classifier->fromErrorField($data)->recordAttempts($this->lastAttempts);
        }

        return $data;
    }

    /**
     * Lecture simple (GET), pour les diagnostics (/api/ps, /api/tags). Une seule tentative, et le
     * résultat ne compte pas pour le disjoncteur : un diagnostic ne doit pas l'ouvrir ni le fermer.
     *
     * @return array<string, mixed>
     */
    public function getJson(string $path): array
    {
        try {
            $response = $this->request()->get($path);
        } catch (ConnectionException $exception) {
            throw $this->classifier->fromConnection($exception);
        }

        if ($response->failed()) {
            $exception = $this->classifier->fromResponse($response);
            $response->toPsrResponse()->getBody()->close();

            throw $exception;
        }

        $data = NdjsonReader::decode($response->body(), self::PROVIDER);

        if (array_key_exists('error', $data)) {
            throw $this->classifier->fromErrorField($data);
        }

        return $data;
    }

    /**
     * Réponse en flux : la requête part tout de suite (une erreur HTTP est levée
     * ici), les lignes sont lues à la demande.
     *
     * En flux, Guzzle coupe une réponse muette après 60 s si read_timeout n'est pas
     * fixé : une demande qui attend son tour derrière une autre (OLLAMA_NUM_PARALLEL=1)
     * serait abandonnée trop tôt. Le délai de réponse vaut donc aussi pour le silence ;
     * Guzzle n'appliquant pas de durée totale en flux, NdjsonReader la limite au même délai.
     *
     * @param  array<string, mixed>  $payload
     * @return Generator<int, array<string, mixed>>
     */
    public function postStream(string $path, array $payload, string $operation = 'stream'): Generator
    {
        $request = $this->request()->withOptions(['stream' => true, 'read_timeout' => $this->timeoutSeconds]);
        $response = $this->send($request, $path, $payload, $operation);

        return $this->guardStream(
            NdjsonReader::lines($response->toPsrResponse()->getBody(), self::PROVIDER, $this->timeoutSeconds),
            $this->lastAttempts,
        );
    }

    /**
     * Les échecs de lecture du flux (silence, coupure, durée totale) deviennent des
     * AiProviderException du bon cas, et une ligne « error » du serveur aussi. Quand
     * l'appelant arrête de lire, le flux est détruit et sa connexion fermée.
     *
     * Seules les erreurs de transport (RuntimeException : Guzzle, PSR-7, durée totale) sont classées :
     * une vraie erreur de programmation traverse sans être déguisée en coupure réseau.
     *
     * @param  Generator<int, array<string, mixed>>  $lines
     * @param  int  $attempts  Appels faits avant l'ouverture du flux (pour les journaux).
     * @return Generator<int, array<string, mixed>>
     */
    private function guardStream(Generator $lines, int $attempts): Generator
    {
        try {
            foreach ($lines as $line) {
                if (array_key_exists('error', $line)) {
                    throw $this->classifier->fromErrorField($line);
                }

                yield $line;
            }
        } catch (RuntimeException $exception) {
            throw $this->classifier->fromStream($exception)->recordAttempts($attempts);
        }
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->asJson()
            ->connectTimeout($this->connectTimeoutSeconds)
            ->timeout($this->timeoutSeconds);

        return $this->apiKey === null ? $request : $request->withToken($this->apiKey);
    }

    /**
     * Envoie la requête, en la retentant tant que l'erreur est passagère et que la
     * politique le permet. Seul le début de l'échange est retenté : une fois la réponse
     * ouverte, plus aucun appel n'est refait (les erreurs de lecture sont levées plus loin).
     *
     * @param  array<string, mixed>  $payload
     */
    private function send(PendingRequest $request, string $path, array $payload, string $operation): Response
    {
        $this->circuit->assertClosed();

        try {
            $response = $this->sendWithRetries($request, $path, $payload, $operation);
        } catch (AiProviderException $exception) {
            $this->circuit->recordFailure($exception);

            throw $exception;
        }

        $this->circuit->recordSuccess();

        return $response;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendWithRetries(PendingRequest $request, string $path, array $payload, string $operation): Response
    {
        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $response = $this->sendOnce($request, $path, $payload);
                $this->lastAttempts = $attempt;

                return $response;
            } catch (AiProviderException $exception) {
                $exception->recordAttempts($attempt);

                if (! $this->retryPolicy->allows($exception, $attempt)) {
                    throw $exception;
                }

                $delayMs = $this->retryPolicy->delayMs($attempt, $exception->retryAfterSeconds);
                $this->logRetry($exception, $operation, $attempt, $delayMs);
                Sleep::usleep($delayMs * self::MICROSECONDS_PER_MILLISECOND);
            }
        }
    }

    /**
     * Mêmes noms que AiFailureLogger : `operation` (chat, stream, embed) et `model` ;
     * `section` (llm, embeddings) nomme le bloc de config/ai.php et le disjoncteur.
     */
    private function logRetry(AiProviderException $exception, string $operation, int $attempt, int $delayMs): void
    {
        Log::warning('Appel au fournisseur d’IA retenté.', [
            'provider' => self::PROVIDER,
            'model' => $this->model,
            'operation' => $operation,
            'section' => $this->section,
            'error' => $exception->kind(),
            'status' => $exception->status,
            'attempt' => $attempt,
            'max_attempts' => $this->retryPolicy->maxAttempts,
            'delay_ms' => $delayMs,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendOnce(PendingRequest $request, string $path, array $payload): Response
    {
        try {
            $response = $request->post($path, $payload);
        } catch (ConnectionException $exception) {
            throw $this->classifier->fromConnection($exception);
        }

        if ($response->failed()) {
            $exception = $this->classifier->fromResponse($response);
            $response->toPsrResponse()->getBody()->close();

            throw $exception;
        }

        return $response;
    }
}
