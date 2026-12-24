<?php

namespace App\Ai\Ollama;

use App\Ai\Exceptions\AiProviderException;
use Generator;
use JsonException;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Lit une réponse NDJSON (un objet JSON par ligne) au fur et à mesure de son
 * arrivée : chaque ligne est donnée dès qu'elle est complète, même si le réseau
 * l'a coupée en plusieurs morceaux. Le flux est toujours fermé à la fin, y compris
 * quand l'appelant arrête de lire : la connexion est coupée et le serveur arrête
 * de générer.
 *
 * Délais : en flux, Guzzle limite chaque silence (read_timeout, il lève alors une
 * exception) mais pas la durée totale ; $timeoutSeconds la limite ici, vérifiée
 * avant chaque lecture.
 */
final class NdjsonReader
{
    private const int READ_BYTES = 8192;

    private const int NANOSECONDS_PER_SECOND = 1_000_000_000;

    /**
     * Au-delà, une ligne sans fin est refusée au lieu de remplir la mémoire
     * (une ligne normale d'Ollama fait moins d'un kilo-octet).
     */
    public const int MAX_LINE_BYTES = 1024 * 1024;

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public static function lines(StreamInterface $body, string $provider, ?float $timeoutSeconds = null): Generator
    {
        $buffer = '';
        $deadline = $timeoutSeconds === null ? null : hrtime(true) + (int) ($timeoutSeconds * self::NANOSECONDS_PER_SECOND);

        try {
            while (! $body->eof()) {
                if ($deadline !== null && hrtime(true) >= $deadline) {
                    throw AiProviderException::connectionFailed($provider);
                }

                $buffer .= self::readChunk($body, $provider);

                while (($end = strpos($buffer, "\n")) !== false) {
                    $line = substr($buffer, 0, $end);
                    $buffer = substr($buffer, $end + 1);

                    if (trim($line) !== '') {
                        yield self::decode($line, $provider);
                    }
                }

                if (strlen($buffer) > self::MAX_LINE_BYTES) {
                    throw AiProviderException::unreadableResponse($provider);
                }
            }

            if (trim($buffer) !== '') {
                yield self::decode($buffer, $provider);
            }
        } finally {
            $body->close();
        }
    }

    /**
     * Un objet JSON ; tout autre contenu est refusé.
     *
     * @return array<string, mixed>
     */
    public static function decode(string $json, string $provider): array
    {
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw AiProviderException::unreadableResponse($provider);
        }

        if (! is_array($data) || (array_is_list($data) && $data !== [])) {
            throw AiProviderException::unreadableResponse($provider);
        }

        /** @var array<string, mixed> $data */
        return $data;
    }

    private static function readChunk(StreamInterface $body, string $provider): string
    {
        try {
            return $body->read(self::READ_BYTES);
        } catch (RuntimeException $exception) {
            throw AiProviderException::connectionFailed($provider, $exception);
        }
    }
}
