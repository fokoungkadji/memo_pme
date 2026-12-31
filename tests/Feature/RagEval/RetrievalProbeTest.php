<?php

namespace Tests\Feature\RagEval;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use InvalidArgumentException;
use Scripts\RagEval\Question;
use Scripts\RagEval\RetrievalProbe;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

/**
 * La sonde du balayage de la recherche (tâche 25.3b) : listes séparées, fusion et extraits réellement
 * envoyés pour 4 et 5, avec les vraies classes. Données validées : l'index FULLTEXT ne voit que celles-là.
 */
class RetrievalProbeTest extends TestCase
{
    use DatabaseTruncation, TruncatesTablesAfterEach;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.rag.hybrid.candidates' => 10, 'ai.rag.synonyms.enabled' => true]);
        $this->app->instance(EmbeddingGenerator::class, new FakeEmbeddingGenerator((int) config('ai.embeddings.dim')));
        $this->user = User::factory()->create();
        $document = Document::factory()->for($this->user)->indexed()->create(['title' => 'Devis de bois', 'original_name' => 'devis.pdf']);
        $contents = [
            'Le total toutes taxes comprises du devis de chêne est de 8 623,20 €.',
            'La fermeture annuelle a lieu en août.',
            'Le mot de passe compte douze caractères.',
            'La période d’essai dure deux mois.',
            'Le vernis sèche entre deux couches.',
            'L’inventaire a lieu en décembre.',
        ];

        foreach ($contents as $position => $content) {
            DocumentChunk::factory()->for($document)->create(['position' => $position, 'content' => $content, 'start_offset' => 0, 'end_offset' => mb_strlen($content)]);
        }
    }

    public function test_it_reports_each_list_the_fusion_and_the_extracts_sent_for_each_depth(): void
    {
        $row = $this->probe();

        $this->assertSame(['vector', 'keywords', 'synonyms'], array_keys($row['lists']));
        $this->assertNotNull($row['lists']['vector'][0]);
        $this->assertSame([1], $row['lists']['keywords']);
        $this->assertNotNull($row['fused_ranks'][0]);
        $this->assertSame([4, 5], array_keys($row['selections']));
        $this->assertCount(4, $row['selections'][4]['documents']);
        $this->assertCount(5, $row['selections'][5]['documents']);
        $this->assertGreaterThan($row['selections'][4]['estimated_tokens'], $row['selections'][5]['estimated_tokens']);
        $this->assertSame(['system', 'user'], array_column($row['selections'][4]['messages'], 'role'));
    }

    public function test_the_rank_of_a_selection_is_the_rank_among_the_extracts_actually_sent(): void
    {
        $row = $this->probe();
        $fused = $row['fused_ranks'][0];

        foreach ([4, 5] as $depth) {
            $this->assertSame([$fused <= $depth ? $fused : null], $row['selections'][$depth]['ranks']);
        }
    }

    public function test_the_probe_leaves_the_account_without_a_reservation(): void
    {
        $this->probe();

        $this->assertSame(0, CreditReservation::query()->count());
    }

    public function test_it_refuses_fewer_candidates_than_extracts(): void
    {
        config(['ai.rag.hybrid.candidates' => 4]);

        $this->expectException(InvalidArgumentException::class);

        $this->probe();
    }

    /**
     * @return array<string, mixed>
     */
    private function probe(): array
    {
        $question = new Question('T03', 'table', 'Quel est le total du devis de chêne ?', [['document' => 'devis.pdf', 'anchor' => '8 623,20 €']]);

        return app(RetrievalProbe::class)->probe($this->user, $question, [4, 5], 2);
    }
}
