<?php

namespace App\Ai\Ollama;

use App\Ai\Exceptions\AiProviderException;

/**
 * Lecture des champs d'une réponse d'Ollama : un champ obligatoire absent ou du
 * mauvais type lève une AiProviderException ; un compteur absent donne null.
 */
final class OllamaPayload
{
    private const int NANOSECONDS_PER_MILLISECOND = 1_000_000;

    /**
     * @param  array<string, mixed>  $data
     */
    public static function string(array $data, string $path): string
    {
        $value = data_get($data, $path);

        if (! is_string($value)) {
            throw AiProviderException::missingField(OllamaClient::PROVIDER, $path);
        }

        return $value;
    }

    /**
     * Un compteur (tokens) : null s'il est absent ou invalide.
     *
     * @param  array<string, mixed>  $data
     */
    public static function counter(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_int($value) && $value >= 0 ? $value : null;
    }

    /**
     * Durée totale annoncée par Ollama (en nanosecondes), en millisecondes ;
     * à défaut, la durée mesurée depuis $startedAt (hrtime en nanosecondes).
     *
     * @param  array<string, mixed>  $data
     */
    public static function durationMs(array $data, int $startedAt): int
    {
        $nanoseconds = self::counter($data, 'total_duration') ?? max(0, hrtime(true) - $startedAt);

        return intdiv($nanoseconds, self::NANOSECONDS_PER_MILLISECOND);
    }

    /**
     * Champ keep_alive d'une requête : absent si rien n'est réglé (le serveur
     * décide). Ollama lit une durée (« 10m ») ou un nombre de secondes (-1 = toujours) ;
     * une chaîne numérique sans unité serait refusée, elle est donc envoyée en nombre.
     *
     * @return array{keep_alive?: string|int}
     */
    public static function keepAlive(?string $keepAlive): array
    {
        if ($keepAlive === null || $keepAlive === '') {
            return [];
        }

        return ['keep_alive' => preg_match('/^-?\d+$/', $keepAlive) === 1 ? (int) $keepAlive : $keepAlive];
    }

    /**
     * Ollama signale certaines erreurs par un champ « error » dans une réponse
     * (ou une ligne du flux) au code 200. Son texte n'est jamais repris.
     *
     * @param  array<string, mixed>  $data
     */
    public static function assertNoError(array $data): void
    {
        if (array_key_exists('error', $data)) {
            throw AiProviderException::providerError(OllamaClient::PROVIDER);
        }
    }
}
