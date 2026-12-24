<?php

namespace App\Ai;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Exceptions\AiStreamInterruptedException;
use Generator;

/**
 * Enveloppe n'importe quel TextGenerator : journalise chaque erreur une seule fois, et
 * quand un flux s'interrompt après avoir donné du texte, lève AiStreamInterruptedException,
 * qui garde ce texte pour que le chat l'affiche avec un message.
 */
final class ObservedTextGenerator implements TextGenerator
{
    public function __construct(
        private readonly TextGenerator $inner,
        private readonly string $model,
        private readonly AiFailureLogger $logger,
    ) {}

    public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult
    {
        $startedAt = hrtime(true);

        try {
            return $this->inner->generate($messages, $options);
        } catch (AiProviderException $exception) {
            $this->logger->failed($exception, 'chat', $this->model, $startedAt);

            throw $exception;
        }
    }

    /**
     * La requête part dès l'appel (comme chez l'adaptateur) : une erreur d'ouverture est
     * levée ici ; celles de la lecture, pendant l'itération.
     */
    public function stream(array $messages, ?GenerationOptions $options = null): Generator
    {
        $startedAt = hrtime(true);

        try {
            $inner = $this->inner->stream($messages, $options);
        } catch (AiProviderException $exception) {
            $this->logger->failed($exception, 'stream', $this->model, $startedAt);

            throw $exception;
        }

        return $this->watch($inner, $startedAt);
    }

    /**
     * @param  Generator<int, TextChunk, mixed, GenerationResult>  $inner
     * @return Generator<int, TextChunk, mixed, GenerationResult>
     */
    private function watch(Generator $inner, int $startedAt): Generator
    {
        $received = '';

        try {
            foreach ($inner as $chunk) {
                $received .= $chunk->text;

                yield $chunk;
            }
        } catch (AiProviderException $exception) {
            $this->logger->failed($exception, 'stream', $this->model, $startedAt, mb_strlen($received));

            throw $received === '' ? $exception : AiStreamInterruptedException::after($received, $exception);
        }

        return $inner->getReturn();
    }
}
