<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\TextChunk;
use App\Ai\Testing\FakeTextGenerator;
use App\Models\CreditReservation;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\RagPromptBuilder;
use App\Services\Rag\Answering\StreamingAnswerGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * L'implémentation provisoire de la génération (enregistrement à la tâche 20.4) : simple,
 * mais déjà branchée sur les vrais services (file d'attente, modèle).
 */
class AnswerStepsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_generator_streams_the_prompt_through_the_queue_and_releases_its_place(): void
    {
        $fake = new FakeTextGenerator(['Réponse du modèle.']);
        $this->app->instance(TextGenerator::class, $fake);
        $context = $this->context('Question')->withPrompt(app(RagPromptBuilder::class)->build($this->context('Question')));

        $stream = app(StreamingAnswerGenerator::class)->generate($context);
        $text = '';
        $ticketOwners = [];

        foreach ($stream as $chunk) {
            $this->assertInstanceOf(TextChunk::class, $chunk);
            $text .= $chunk->text;
            $ticketOwners[] = DB::table('ai_queue_tickets')->value('user_id');
        }

        $this->assertSame('Réponse du modèle.', $text);
        $this->assertSame('Réponse du modèle.', $stream->getReturn()->text);
        $fake->assertSent(fn (array $messages, GenerationOptions $options): bool => $messages === $context->prompt
            && $options->stop === RagPromptBuilder::STOP_SEQUENCES
            && $options->maxTokens === (int) config('ai.llm.max_tokens'));
        $this->assertSame([$context->user->id], array_values(array_unique($ticketOwners)));
        $this->assertSame(0, DB::table('ai_queue_tickets')->count());
    }

    public function test_the_generator_announces_its_turn_before_sending_the_prompt(): void
    {
        $fake = new FakeTextGenerator(['Réponse.']);
        $this->app->instance(TextGenerator::class, $fake);
        $context = $this->context('Question')->withPrompt(app(RagPromptBuilder::class)->build($this->context('Question')));
        $positions = [];

        app(StreamingAnswerGenerator::class)->generate($context, function (int $position) use (&$positions, $fake): void {
            $positions[] = $position;
            $fake->assertNothingSent();
        });

        $this->assertSame([1], $positions);
    }

    private function context(string $question = 'Question'): AnswerContext
    {
        $user = User::factory()->create();

        return new AnswerContext($user, $question, CreditReservation::factory()->for($user)->create());
    }
}
