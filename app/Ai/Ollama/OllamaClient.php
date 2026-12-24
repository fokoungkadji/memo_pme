<?php

namespace App\Ai\Ollama;

use App\Ai\Exceptions\AiProviderException;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Seul endroit qui parle HTTP au serveur Ollama (API native : /api/chat,
 * /api/embed) et qui traduit ses échecs en AiProviderException. La tâche 18.5
 * enrichira la gestion des erreurs ici, sans toucher aux adaptateurs.
 */
final class OllamaClient
{
    public const string PROVIDER = 'ollama';

    public function __construct(
        private readonly string $baseUrl,
        private readonly ?string $apiKey,
        private readonly int $connectTimeoutSeconds,
        private readonly int $timeoutSeconds,
    ) {}

    /**
     * Réglages d'une section de config/ai.php : « llm » ou « embeddings ».
     */
    public static function fromConfig(string $section): self
    {
        $apiKey = trim((string) config("ai.{$section}.key"));

        return new self(
            baseUrl: rtrim((string) config("ai.{$section}.url"), '/'),
            apiKey: $apiKey === '' ? null : $apiKey,
            connectTimeoutSeconds: (int) config("ai.{$section}.connect_timeout"),
            timeoutSeconds: (int) config("ai.{$section}.timeout"),
        );
    }

    /**
     * Réponse complète, décodée.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function postJson(string $path, array $payload): array
    {
        $response = $this->send($this->request(), $path, $payload);

        return NdjsonReader::decode($response->body(), self::PROVIDER);
    }

    /**
     * Réponse en flux : la requête part tout de suite (une erreur HTTP est levée
     * ici), les lignes sont lues à la demande.
     *
     * En flux, Guzzle coupe une réponse muette après 60 s si read_timeout n'est pas
     * fixé : une demande qui attend son tour derrière une autre (OLLAMA_NUM_PARALLEL=1)
     * serait abandonnée trop tôt. Le délai de réponse vaut donc aussi pour le silence ;
     * Guzzle n'appliquant pas de durée totale en flux, NdjsonReader la limite au même délai.
     *
     * @param  array<string, mixed>  $payload
     * @return Generator<int, array<string, mixed>>
     */
    public function postStream(string $path, array $payload): Generator
    {
        $request = $this->request()->withOptions(['stream' => true, 'read_timeout' => $this->timeoutSeconds]);
        $response = $this->send($request, $path, $payload);

        return NdjsonReader::lines($response->toPsrResponse()->getBody(), self::PROVIDER, $this->timeoutSeconds);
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
     * @param  array<string, mixed>  $payload
     */
    private function send(PendingRequest $request, string $path, array $payload): Response
    {
        try {
            $response = $request->post($path, $payload);
        } catch (ConnectionException $exception) {
            throw AiProviderException::connectionFailed(self::PROVIDER, $exception);
        }

        if ($response->failed()) {
            $response->toPsrResponse()->getBody()->close();

            throw AiProviderException::httpError(self::PROVIDER, $response->status());
        }

        return $response;
    }
}
