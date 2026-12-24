<?php

namespace App\Ai\Ollama;

use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Petit disjoncteur : après `failure_threshold` pannes consécutives du serveur (connexion
 * refusée, erreur 5xx), plus aucun appel n'est fait pendant `open_seconds` ; la réponse
 * « indisponible » est immédiate. Passé ce délai, un appel d'essai part : un succès referme
 * le circuit, un échec le rouvre aussitôt. Un circuit par section (génération, embeddings),
 * partagé entre les processus par le cache.
 *
 * Ne comptent que les vraies pannes (AiProviderUnavailableException::$outage) : un délai
 * de génération, un quota, un modèle introuvable ou une réponse invalide n'ouvrent rien.
 */
final readonly class OllamaCircuitBreaker
{
    /** Les échecs plus vieux que cela ne comptent plus. */
    private const int FAILURE_WINDOW_SECONDS = 120;

    public function __construct(
        private string $section,
        private int $failureThreshold,
        private int $openSeconds,
    ) {}

    public static function fromConfig(string $section): self
    {
        return new self(
            $section,
            max(1, (int) config('ai.circuit.failure_threshold', 3)),
            max(1, (int) config('ai.circuit.open_seconds', 15)),
        );
    }

    /**
     * @throws AiProviderUnavailableException si le circuit est ouvert
     */
    public function assertClosed(): void
    {
        if (Cache::has($this->key('open'))) {
            throw AiProviderUnavailableException::circuitOpen(OllamaClient::PROVIDER);
        }
    }

    public function recordSuccess(): void
    {
        Cache::forget($this->key('failures'));
    }

    public function recordFailure(AiProviderException $exception): void
    {
        if (! $exception instanceof AiProviderUnavailableException || ! $exception->outage) {
            return;
        }

        Cache::add($this->key('failures'), 0, self::FAILURE_WINDOW_SECONDS);
        $failures = (int) Cache::increment($this->key('failures'));

        if ($failures >= $this->failureThreshold) {
            Cache::put($this->key('open'), true, $this->openSeconds);
            Log::error('Fournisseur d’IA mis de côté après plusieurs pannes.', [
                'provider' => OllamaClient::PROVIDER,
                'operation' => $this->section,
                'consecutive_failures' => $failures,
                'open_seconds' => $this->openSeconds,
                'error' => $exception->kind(),
                'status' => $exception->status,
            ]);
        }
    }

    private function key(string $name): string
    {
        return "ai:circuit:{$this->section}:{$name}";
    }
}
