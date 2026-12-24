<?php

namespace Tests\Fixtures;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use Generator;
use LogicException;
use Throwable;

/**
 * Faux modèle de génération au déroulement scénarisé : envoie ses morceaux puis, si une
 * erreur est prévue, la lève au milieu du flux. Note la fermeture du flux, pour vérifier
 * qu'un lecteur qui s'arrête libère bien le flux sous-jacent.
 */
final class ScriptedTextGenerator implements TextGenerator
{
    public bool $streamClosed = false;

    /**
     * @param  list<string>  $chunks
     */
    public function __construct(private readonly array $chunks, private readonly ?Throwable $failure = null) {}

    public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult
    {
        throw new LogicException('Non utilisé.');
    }

    public function stream(array $messages, ?GenerationOptions $options = null): Generator
    {
        return $this->pieces();
    }

    /**
     * @return Generator<int, TextChunk, mixed, GenerationResult>
     */
    private function pieces(): Generator
    {
        try {
            foreach ($this->chunks as $chunk) {
                yield new TextChunk($chunk);
            }

            if ($this->failure !== null) {
                throw $this->failure;
            }

            return new GenerationResult(implode('', $this->chunks), 'llama3.2', null, null, 0);
        } finally {
            $this->streamClosed = true;
        }
    }
}
