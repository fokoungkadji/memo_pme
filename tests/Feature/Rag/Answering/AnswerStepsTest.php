<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\TextChunk;
use App\Ai\Testing\FakeTextGenerator;
use App\Enums\ChatRole;
use App\Models\CreditReservation;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\BasicPromptBuilder;
use App\Services\Rag\Answering\StreamingAnswerGenerator;
use App\Services\Rag\Answering\VectorChunkRetriever;
use App\Services\Rag\ChunkMatch;
use App\Services\Rag\VectorSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

/**
 * Les implémentations provisoires des étapes à venir (recherche 20.2, prompt 20.3,
 * génération 20.4) : simples, mais déjà branchées sur les vrais services.
 */
class AnswerStepsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_retriever_asks_the_vector_search_for_top_k_chunks_of_the_user(): void
    {
        config(['ai.rag.top_k' => 3]);
        $context = $this->context()->withQueryVector([0.1, 0.2]);
        $match = $this->match('Note', 'Texte');
        $search = Mockery::mock(VectorSearch::class);
        $search->expects('search')->with($context->user, [0.1, 0.2], 3)->andReturn([$match]);
        $this->app->instance(VectorSearch::class, $search);

        $this->assertSame([$match], app(VectorChunkRetriever::class)->retrieve($context));
    }

    public function test_the_prompt_has_instructions_then_numbered_extracts_and_the_question(): void
    {
        $context = $this->context('Quel est le plafond ?')->withMatches([
            $this->match('Note de frais', 'Le plafond est de 25 euros.'),
            $this->match('Note de service', 'Le plafond passe à 28 euros.'),
        ]);

        $messages = (new BasicPromptBuilder)->build($context);

        $this->assertSame([ChatRole::System, ChatRole::User], array_map(fn ($message) => $message->role, $messages));
        $this->assertStringContainsString('extraits', $messages[0]->content);
        $this->assertStringContainsString("[1] Note de frais\nLe plafond est de 25 euros.", $messages[1]->content);
        $this->assertStringContainsString("[2] Note de service\nLe plafond passe à 28 euros.", $messages[1]->content);
        $this->assertStringEndsWith('Quel est le plafond ?', $messages[1]->content);
    }

    public function test_the_prompt_says_so_when_nothing_was_found(): void
    {
        $messages = (new BasicPromptBuilder)->build($this->context('Question'));

        $this->assertStringContainsString(BasicPromptBuilder::NO_EXTRACT, $messages[1]->content);
    }

    public function test_the_generator_streams_the_prompt_through_the_queue_and_releases_its_place(): void
    {
        $fake = new FakeTextGenerator(['Réponse du modèle.']);
        $this->app->instance(TextGenerator::class, $fake);
        $context = $this->context('Question')->withPrompt((new BasicPromptBuilder)->build($this->context('Question')));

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
        $fake->assertSent(fn (array $messages): bool => $messages === $context->prompt);
        $this->assertSame([$context->user->id], array_values(array_unique($ticketOwners)));
        $this->assertSame(0, DB::table('ai_queue_tickets')->count());
    }

    public function test_the_generator_announces_its_turn_before_sending_the_prompt(): void
    {
        $fake = new FakeTextGenerator(['Réponse.']);
        $this->app->instance(TextGenerator::class, $fake);
        $context = $this->context('Question')->withPrompt((new BasicPromptBuilder)->build($this->context('Question')));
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

    private function match(string $title, string $content): ChunkMatch
    {
        return new ChunkMatch(1, 1, $title, 0, $content, 0, mb_strlen($content), null, 0.1);
    }
}
