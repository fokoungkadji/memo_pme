<?php

namespace App\Ai\Ollama;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\ChatMessage;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Ai\Exceptions\AiNetworkException;
use Generator;
use InvalidArgumentException;

/**
 * Génération par Ollama (POST /api/chat). La réponse donne les tokens en entrée
 * (prompt_eval_count), en sortie (eval_count) et la durée totale.
 */
final class OllamaTextGenerator implements TextGenerator
{
    private const string PATH = '/api/chat';

    public function __construct(
        private readonly OllamaClient $client,
        private readonly string $model,
        private readonly ?string $keepAlive = null,
        private readonly ?int $contextTokens = null,
    ) {}

    public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult
    {
        $startedAt = hrtime(true);
        $data = $this->client->postJson(self::PATH, $this->payload($messages, $options, stream: false), 'chat');

        return $this->result(OllamaPayload::string($data, 'message.content'), $data, $startedAt);
    }

    /**
     * La requête part dès l'appel ; les morceaux sont lus au fur et à mesure.
     * Arrêter la lecture ferme la connexion, et Ollama arrête de générer.
     */
    public function stream(array $messages, ?GenerationOptions $options = null): Generator
    {
        $startedAt = hrtime(true);
        $lines = $this->client->postStream(self::PATH, $this->payload($messages, $options, stream: true), 'stream');

        return $this->chunks($lines, $startedAt);
    }

    /**
     * @param  Generator<int, array<string, mixed>>  $lines
     * @return Generator<int, TextChunk, mixed, GenerationResult>
     */
    private function chunks(Generator $lines, int $startedAt): Generator
    {
        $text = '';

        foreach ($lines as $line) {
            $isLast = ($line['done'] ?? false) === true;
            $piece = $isLast ? (string) data_get($line, 'message.content', '') : OllamaPayload::string($line, 'message.content');

            if ($piece !== '') {
                $text .= $piece;

                yield new TextChunk($piece);
            }

            if ($isLast) {
                return $this->result($text, $line, $startedAt);
            }
        }

        throw AiNetworkException::incompleteStream(OllamaClient::PROVIDER);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function result(string $text, array $data, int $startedAt): GenerationResult
    {
        $model = $data['model'] ?? null;

        return new GenerationResult(
            text: $text,
            model: is_string($model) && $model !== '' ? $model : $this->model,
            inputTokens: OllamaPayload::counter($data, 'prompt_eval_count'),
            outputTokens: OllamaPayload::counter($data, 'eval_count'),
            durationMs: OllamaPayload::durationMs($data, $startedAt),
        );
    }

    /**
     * @param  list<ChatMessage>  $messages
     * @return array<string, mixed>
     */
    private function payload(array $messages, ?GenerationOptions $options, bool $stream): array
    {
        if ($messages === []) {
            throw new InvalidArgumentException('Une demande au modèle contient au moins un message.');
        }

        $options ??= GenerationOptions::fromConfig();

        $ollamaOptions = ['temperature' => $options->temperature, 'num_predict' => $options->maxTokens];

        // Toujours la même taille de contexte que le préchauffage : une autre valeur rechargerait le modèle.
        if ($this->contextTokens !== null) {
            $ollamaOptions['num_ctx'] = $this->contextTokens;
        }

        if ($options->stop !== []) {
            $ollamaOptions['stop'] = $options->stop;
        }

        return [
            'model' => $this->model,
            'messages' => array_map(
                fn (ChatMessage $message): array => ['role' => $message->role->value, 'content' => $message->content],
                $messages,
            ),
            'stream' => $stream,
            'options' => $ollamaOptions,
        ] + OllamaPayload::keepAlive($this->keepAlive);
    }
}
