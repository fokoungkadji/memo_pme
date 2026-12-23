<?php

namespace Tests\Feature\Ai;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\ChatMessage;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Ai\Testing\FakeTextGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

class FakeTextGeneratorTest extends TestCase
{
    public function test_it_implements_the_contract(): void
    {
        $this->assertInstanceOf(TextGenerator::class, new FakeTextGenerator);
    }

    public function test_it_gives_a_predictable_answer_by_default(): void
    {
        $result = (new FakeTextGenerator)->generate([ChatMessage::user('Quel est le délai ?')]);

        $this->assertSame(FakeTextGenerator::DEFAULT_RESPONSE, $result->text);
        $this->assertSame(FakeTextGenerator::DEFAULT_MODEL, $result->model);
        $this->assertSame(4, $result->inputTokens);
        $this->assertSame(2, $result->outputTokens);
        $this->assertSame(0, $result->durationMs);
    }

    public function test_it_gives_the_queued_answers_in_order(): void
    {
        $fake = new FakeTextGenerator(['Trente jours.', 'Je ne sais pas.']);

        $this->assertSame('Trente jours.', $fake->generate([ChatMessage::user('A')])->text);
        $this->assertSame('Je ne sais pas.', $fake->generate([ChatMessage::user('B')])->text);
        $this->assertSame(FakeTextGenerator::DEFAULT_RESPONSE, $fake->generate([ChatMessage::user('C')])->text);
    }

    public function test_it_streams_the_answer_piece_by_piece_then_gives_the_result(): void
    {
        $fake = (new FakeTextGenerator)->respondWith('Le délai est de trente jours.');

        $stream = $fake->stream([ChatMessage::user('Quel est le délai ?')]);
        $pieces = [];

        foreach ($stream as $chunk) {
            $this->assertInstanceOf(TextChunk::class, $chunk);
            $pieces[] = $chunk->text;
        }

        $this->assertSame(['Le', ' délai', ' est', ' de', ' trente', ' jours.'], $pieces);
        $result = $stream->getReturn();
        $this->assertInstanceOf(GenerationResult::class, $result);
        $this->assertSame('Le délai est de trente jours.', $result->text);
        $this->assertSame(6, $result->outputTokens);
    }

    public function test_a_stream_is_recorded_even_before_it_is_read(): void
    {
        $fake = new FakeTextGenerator;

        $fake->stream([ChatMessage::user('Bonjour')]);

        $fake->assertSentCount(1);
        $this->assertSame('stream', $fake->calls()[0]['method']);
    }

    public function test_it_records_the_messages_and_the_options(): void
    {
        $fake = new FakeTextGenerator;
        $options = new GenerationOptions(temperature: 0.0, maxTokens: 50);

        $fake->generate([ChatMessage::system('Consignes'), ChatMessage::user('Question')], $options);

        $call = $fake->calls()[0];
        $this->assertSame('generate', $call['method']);
        $this->assertSame('Question', $call['messages'][1]->content);
        $this->assertSame($options, $call['options']);
        $fake->assertSent(fn (array $messages, GenerationOptions $sent): bool => $messages[0]->content === 'Consignes' && $sent->maxTokens === 50);
    }

    public function test_missing_options_come_from_the_configuration(): void
    {
        $fake = new FakeTextGenerator;

        $fake->generate([ChatMessage::user('Question')]);

        $this->assertSame(300, $fake->calls()[0]['options']->maxTokens);
        $this->assertSame(0.2, $fake->calls()[0]['options']->temperature);
    }

    public function test_assert_sent_fails_when_nothing_matches(): void
    {
        $fake = new FakeTextGenerator;
        $fake->generate([ChatMessage::user('Question')]);

        $this->expectException(AssertionFailedError::class);

        $fake->assertSent(fn (array $messages): bool => $messages[0]->content === 'Autre');
    }

    public function test_assert_nothing_sent(): void
    {
        $fake = new FakeTextGenerator;
        $fake->assertNothingSent();

        $fake->generate([ChatMessage::user('Question')]);

        $this->expectException(AssertionFailedError::class);
        $fake->assertNothingSent();
    }

    public function test_an_empty_conversation_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new FakeTextGenerator)->generate([]);
    }
}
