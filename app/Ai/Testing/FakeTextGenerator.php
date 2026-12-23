<?php

namespace App\Ai\Testing;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\ChatMessage;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use Generator;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;

/**
 * Faux modèle de génération (LLM_PROVIDER=fake) : réponses prévisibles, aucun appel
 * réseau, et enregistrement de chaque demande pour les vérifier dans un test.
 *
 * Les réponses données au constructeur ou par `respondWith()` sortent dans l'ordre ;
 * ensuite, DEFAULT_RESPONSE. Les tokens sont comptés en mots, la durée vaut 0.
 */
final class FakeTextGenerator implements TextGenerator
{
    public const string DEFAULT_MODEL = 'fake-llm';

    public const string DEFAULT_RESPONSE = 'Réponse simulée.';

    /** @var list<array{method: 'generate'|'stream', messages: list<ChatMessage>, options: GenerationOptions}> */
    private array $calls = [];

    /**
     * @param  list<string>  $responses
     */
    public function __construct(
        private array $responses = [],
        private readonly string $model = self::DEFAULT_MODEL,
    ) {}

    public function respondWith(string ...$responses): self
    {
        array_push($this->responses, ...array_values($responses));

        return $this;
    }

    public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult
    {
        return $this->resultFor($this->record('generate', $messages, $options), $messages);
    }

    /**
     * La demande est enregistrée dès l'appel, avant la lecture des morceaux.
     */
    public function stream(array $messages, ?GenerationOptions $options = null): Generator
    {
        $result = $this->resultFor($this->record('stream', $messages, $options), $messages);

        return $this->chunks($result);
    }

    /**
     * @return list<array{method: 'generate'|'stream', messages: list<ChatMessage>, options: GenerationOptions}>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    /**
     * @param  callable(list<ChatMessage>, GenerationOptions): bool  $callback
     */
    public function assertSent(callable $callback): void
    {
        $matching = array_filter($this->calls, fn (array $call): bool => $callback($call['messages'], $call['options']));

        Assert::assertNotEmpty($matching, 'Aucune demande envoyée au modèle ne correspond.');
    }

    public function assertSentCount(int $count): void
    {
        Assert::assertCount($count, $this->calls, 'Nombre de demandes envoyées au modèle inattendu.');
    }

    public function assertNothingSent(): void
    {
        Assert::assertSame([], $this->calls, 'Une demande a été envoyée au modèle.');
    }

    /**
     * @param  'generate'|'stream'  $method
     * @param  list<ChatMessage>  $messages
     */
    private function record(string $method, array $messages, ?GenerationOptions $options): string
    {
        if ($messages === []) {
            throw new InvalidArgumentException('Une demande au modèle contient au moins un message.');
        }

        $this->calls[] = ['method' => $method, 'messages' => $messages, 'options' => $options ?? GenerationOptions::fromConfig()];

        return array_shift($this->responses) ?? self::DEFAULT_RESPONSE;
    }

    /**
     * @param  list<ChatMessage>  $messages
     */
    private function resultFor(string $text, array $messages): GenerationResult
    {
        $prompt = implode(' ', array_map(fn (ChatMessage $message): string => $message->content, $messages));

        return new GenerationResult(
            text: $text,
            model: $this->model,
            inputTokens: self::countWords($prompt),
            outputTokens: self::countWords($text),
            durationMs: 0,
        );
    }

    /**
     * Un morceau par mot, avec l'espace qui le précède.
     *
     * @return Generator<int, TextChunk, mixed, GenerationResult>
     */
    private function chunks(GenerationResult $result): Generator
    {
        foreach (preg_split('/(?=\s)/u', $result->text, flags: PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            yield new TextChunk($piece);
        }

        return $result;
    }

    private static function countWords(string $text): int
    {
        return (int) preg_match_all('/[\p{L}\p{N}]+/u', $text);
    }
}
