<?php

namespace Tests\Feature\RagEval;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Ai\Testing\FakeTextGenerator;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\RagPromptBuilder;
use App\Services\Rag\ChunkMatch;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Scripts\RagEval\EndToEndRunner;
use Scripts\RagEval\Question;
use Scripts\RagEval\TrialClassifier;
use Scripts\RagEval\TrialResult;
use Scripts\RagEval\Verdict;
use Tests\TestCase;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

/**
 * L'évaluation de bout en bout (tâche 20.6) classe correctement ce que rend la VRAIE chaîne
 * AskQuestion (prompt, génération, citations, « je ne trouve pas »), avec les faux fournisseurs.
 */
class EndToEndRunnerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $document = Document::factory()->for($this->user)->indexed()->create(['title' => 'Note de service', 'original_name' => 'note-2026.pdf']);
        $chunk = DocumentChunk::factory()->for($document)->create(['position' => 0, 'content' => 'Le plafond est de 28 € par personne.', 'start_offset' => 0, 'end_offset' => 36]);
        $match = new ChunkMatch($chunk->id, $document->id, 'Note de service', 0, $chunk->content, 0, 36, null, 0.2);

        $this->app->instance(EmbeddingGenerator::class, new FakeEmbeddingGenerator((int) config('ai.embeddings.dim')));
        $this->app->instance(ChunkRetriever::class, new class([$match]) implements ChunkRetriever
        {
            /** @param list<ChunkMatch> $matches */
            public function __construct(private readonly array $matches) {}

            public function retrieve(AnswerContext $context): array
            {
                return $this->matches;
            }
        });
    }

    public function test_a_right_answer_citing_the_expected_document_is_correct_with_its_source(): void
    {
        $result = $this->judge($this->answerable(), 'Le plafond est de 28 € par personne [1].');

        $this->assertSame(Verdict::Answered, $result->verdict);
        $this->assertTrue($result->correct);
        $this->assertTrue($result->sourceOk);
        $this->assertFalse($result->inventedCitation);
        $this->assertNotNull($result->firstWordMs);
    }

    public function test_the_not_found_phrase_is_wrong_for_an_answerable_question_and_right_otherwise(): void
    {
        $this->assertSame(Verdict::NotFoundWrongly, $this->judge($this->answerable(), RagPromptBuilder::NOT_FOUND_ANSWER)->verdict);
        $this->assertSame(Verdict::NotFoundRightly, $this->judge(new Question('A06', 'absent', 'Quelle est la capitale de l’Australie ?', []), RagPromptBuilder::NOT_FOUND_ANSWER)->verdict);
    }

    public function test_a_citation_number_with_no_matching_excerpt_is_an_invented_citation(): void
    {
        $result = $this->judge($this->answerable(), 'Le plafond est de 28 € [1][5].');

        $this->assertTrue($result->inventedCitation);
        $this->assertTrue($result->sourceOk);
    }

    public function test_an_answer_to_an_unanswerable_question_is_an_invented_answer(): void
    {
        $this->assertSame(Verdict::InventedAnswer, $this->judge(new Question('A04', 'absent', 'Quel est le numéro de SIRET ?', []), 'Le SIRET est 123 [1].')->verdict);
    }

    public function test_a_generation_failure_is_an_error_trial_and_the_run_goes_on(): void
    {
        $this->app->instance(TextGenerator::class, new class implements TextGenerator
        {
            public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult
            {
                throw new RuntimeException('panne');
            }

            public function stream(array $messages, ?GenerationOptions $options = null): Generator
            {
                throw new RuntimeException('panne');
            }
        });

        $trial = app(EndToEndRunner::class)->run($this->user, $this->answerable(), 1);

        $this->assertSame(Verdict::Error, TrialClassifier::classify($this->answerable(), $trial)->verdict);
        $this->assertSame(RuntimeException::class, $trial->error);
    }

    private function answerable(): Question
    {
        return new Question('M01', 'multi', 'Quel est le plafond de remboursement d’un repas d’affaires ?', [['document' => 'note-2026.pdf', 'anchor' => '28 €']], answer: ['28']);
    }

    private function judge(Question $question, string $modelAnswer): TrialResult
    {
        $this->app->instance(TextGenerator::class, new FakeTextGenerator([$modelAnswer]));
        $trial = app(EndToEndRunner::class)->run($this->user->refresh(), $question, 1);

        return TrialClassifier::classify($question, $trial);
    }
}
