<?php

namespace Tests\Unit\Ai;

use App\Ai\Data\ChatMessage;
use App\Ai\Data\EmbeddingResult;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Enums\ChatRole;
use Error;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class DataObjectsTest extends TestCase
{
    /**
     * @return array<string, array{class-string}>
     */
    public static function dataClasses(): array
    {
        return [
            'message' => [ChatMessage::class],
            'options' => [GenerationOptions::class],
            'résultat de génération' => [GenerationResult::class],
            'morceau de streaming' => [TextChunk::class],
            'résultat des embeddings' => [EmbeddingResult::class],
        ];
    }

    /**
     * @param  class-string  $class
     */
    #[DataProvider('dataClasses')]
    public function test_every_data_class_is_final_and_read_only(string $class): void
    {
        $reflection = new ReflectionClass($class);

        $this->assertTrue($reflection->isFinal(), "{$class} doit être final.");
        $this->assertTrue($reflection->isReadOnly(), "{$class} doit être readonly.");
    }

    public function test_a_message_cannot_be_changed_after_creation(): void
    {
        $message = ChatMessage::user('Bonjour');

        $this->expectException(Error::class);

        /** @phpstan-ignore property.readOnlyAssignOutOfClass */
        $message->content = 'Autre chose';
    }

    public function test_messages_are_built_with_their_role(): void
    {
        $system = ChatMessage::system('Réponds en français.');
        $user = ChatMessage::user('Quel est le délai de paiement ?');

        $this->assertSame(ChatRole::System, $system->role);
        $this->assertSame('Réponds en français.', $system->content);
        $this->assertSame(ChatRole::User, $user->role);
        $this->assertSame('system', ChatRole::System->value);
        $this->assertSame('user', ChatRole::User->value);
    }

    public function test_an_empty_message_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ChatMessage::user("  \n ");
    }

    public function test_options_keep_their_values(): void
    {
        $options = new GenerationOptions(temperature: 0.2, maxTokens: 300, stop: ['FIN']);

        $this->assertSame(0.2, $options->temperature);
        $this->assertSame(300, $options->maxTokens);
        $this->assertSame(['FIN'], $options->stop);
    }

    public function test_changing_an_option_returns_a_copy(): void
    {
        $options = new GenerationOptions(temperature: 0.2, maxTokens: 300);

        $changed = $options->withTemperature(0.0)->withMaxTokens(50)->withStop(['###']);

        $this->assertNotSame($options, $changed);
        $this->assertSame(0.2, $options->temperature);
        $this->assertSame(300, $options->maxTokens);
        $this->assertSame([], $options->stop);
        $this->assertSame(0.0, $changed->temperature);
        $this->assertSame(50, $changed->maxTokens);
        $this->assertSame(['###'], $changed->stop);
    }

    /**
     * @return array<string, array{float, int, list<string>}>
     */
    public static function invalidOptions(): array
    {
        return [
            'température négative' => [-0.1, 300, []],
            'température trop haute' => [2.1, 300, []],
            'aucun token' => [0.2, 0, []],
            'mot d\'arrêt vide' => [0.2, 300, ['']],
        ];
    }

    /**
     * @param  list<string>  $stop
     */
    #[DataProvider('invalidOptions')]
    public function test_invalid_options_are_refused(float $temperature, int $maxTokens, array $stop): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GenerationOptions($temperature, $maxTokens, $stop);
    }

    public function test_a_generation_result_keeps_what_the_provider_reported(): void
    {
        $result = new GenerationResult(text: 'Trente jours.', model: 'llama3.2', inputTokens: 812, outputTokens: 4, durationMs: 18_500);

        $this->assertSame('Trente jours.', $result->text);
        $this->assertSame('llama3.2', $result->model);
        $this->assertSame(812, $result->inputTokens);
        $this->assertSame(4, $result->outputTokens);
        $this->assertSame(18_500, $result->durationMs);
    }

    public function test_token_counts_may_be_unknown(): void
    {
        $result = new GenerationResult(text: 'Oui.', model: 'modèle', inputTokens: null, outputTokens: null, durationMs: 0);

        $this->assertNull($result->inputTokens);
        $this->assertNull($result->outputTokens);
    }

    public function test_a_negative_duration_or_token_count_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new GenerationResult(text: 'Oui.', model: 'modèle', inputTokens: -1, outputTokens: 1, durationMs: 10);
    }

    public function test_a_chunk_keeps_its_text(): void
    {
        $this->assertSame(' jours', (new TextChunk(' jours'))->text);
    }

    public function test_an_embedding_result_gives_its_vectors_and_dimensions(): void
    {
        $result = new EmbeddingResult(vectors: [[0.1, 0.2, 0.3], [0.4, 0.5, 0.6]], model: 'nomic-embed-text', inputTokens: 12, durationMs: 40);

        $this->assertSame([0.1, 0.2, 0.3], $result->first());
        $this->assertSame(3, $result->dimensions());
        $this->assertCount(2, $result->vectors);
        $this->assertSame('nomic-embed-text', $result->model);
        $this->assertSame(12, $result->inputTokens);
        $this->assertSame(40, $result->durationMs);
    }

    /**
     * @return array<string, array{list<list<float>>}>
     */
    public static function invalidVectors(): array
    {
        return [
            'aucun vecteur' => [[]],
            'vecteur vide' => [[[]]],
            'tailles différentes' => [[[0.1, 0.2], [0.3]]],
        ];
    }

    /**
     * @param  list<list<float>>  $vectors
     */
    #[DataProvider('invalidVectors')]
    public function test_invalid_vectors_are_refused(array $vectors): void
    {
        $this->expectException(InvalidArgumentException::class);

        new EmbeddingResult(vectors: $vectors, model: 'modèle', inputTokens: null, durationMs: 1);
    }
}
