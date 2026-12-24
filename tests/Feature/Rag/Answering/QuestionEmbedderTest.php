<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiTimeoutException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Services\Rag\Answering\QuestionEmbedder;
use Tests\Feature\Rag\Answering\Fakes\LoggingEmbeddings;
use Tests\Feature\Rag\Answering\Fakes\StepLog;
use Tests\TestCase;

class QuestionEmbedderTest extends TestCase
{
    private FakeEmbeddingGenerator $embeddings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->embeddings = new FakeEmbeddingGenerator((int) config('ai.embeddings.dim'));
        $this->app->instance(EmbeddingGenerator::class, $this->embeddings);
    }

    public function test_the_query_prefix_is_put_in_front_of_the_question(): void
    {
        config(['ai.embeddings.query_prefix' => 'search_query:']);

        $vector = app(QuestionEmbedder::class)->embed('Quel est le plafond des repas ?');

        $this->embeddings->assertEmbedded('search_query: Quel est le plafond des repas ?');
        $this->assertSame($this->embeddings->embed('search_query: Quel est le plafond des repas ?')->first(), $vector);
        $this->assertCount((int) config('ai.embeddings.dim'), $vector);
    }

    public function test_an_empty_prefix_sends_the_question_alone(): void
    {
        config(['ai.embeddings.query_prefix' => '']);

        app(QuestionEmbedder::class)->embed('Quel est le plafond ?');

        $this->embeddings->assertEmbedded('Quel est le plafond ?');
    }

    public function test_the_document_prefix_is_never_used_for_a_question(): void
    {
        config(['ai.embeddings.query_prefix' => 'search_query:', 'ai.embeddings.document_prefix' => 'search_document:']);

        app(QuestionEmbedder::class)->embed('Télétravail');

        $this->assertSame([['search_query: Télétravail']], $this->embeddings->calls());
    }

    public function test_an_ai_error_is_passed_on_unchanged(): void
    {
        $failure = AiTimeoutException::waitingForResponse('ollama');
        $this->app->instance(EmbeddingGenerator::class, new LoggingEmbeddings(new StepLog, $this->embeddings, $failure));

        try {
            app(QuestionEmbedder::class)->embed('Question');
            $this->fail('L’erreur de l’IA aurait dû remonter.');
        } catch (AiTimeoutException $exception) {
            $this->assertSame($failure, $exception);
        }
    }
}
