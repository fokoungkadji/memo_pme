<?php

namespace Tests\Feature\Rag\Answering;

use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\ChunkMatch;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

/**
 * La recherche hybride réelle (VectorSearch + KeywordSearch + fusion) sur la base. Données
 * validées pour de vrai : l'index FULLTEXT d'InnoDB ne voit pas les lignes non validées.
 */
class HybridChunkRetrieverIsolationTest extends TestCase
{
    use DatabaseTruncation, TruncatesTablesAfterEach;

    public function test_another_users_chunks_never_come_back_by_either_search(): void
    {
        $mine = Document::factory()->indexed()->create();
        $theirs = Document::factory()->indexed()->create();
        // Même texte, même vecteur, chez l'autre compte : les deux recherches le trouveraient sans filtre.
        foreach (range(0, 5) as $position) {
            $this->chunk($theirs, 'Plafond des repas : 28 euros.', $position, $this->axis(0));
        }
        $ownByWords = $this->chunk($mine, 'Plafond des repas : 25 euros.', 0, $this->axis(1));
        $ownBySense = $this->chunk($mine, 'Déjeuner avec un client.', 1, $this->axis(0));

        $context = (new AnswerContext($mine->user, 'Quel est le plafond des repas ?', CreditReservation::factory()->for($mine->user)->create()))
            ->withQueryVector($this->axis(0));
        $matches = app(ChunkRetriever::class)->retrieve($context);

        $ids = array_map(fn (ChunkMatch $match): int => $match->chunkId, $matches);
        sort($ids);
        $this->assertSame([$ownByWords->id, $ownBySense->id], $ids);
        $this->assertSame([$mine->id], array_values(array_unique(array_map(fn (ChunkMatch $match): int => $match->documentId, $matches))));
    }

    public function test_a_chunk_found_by_both_searches_comes_first_and_only_once(): void
    {
        $document = Document::factory()->indexed()->create();
        $both = $this->chunk($document, 'Plafond des repas : 25 euros.', 0, $this->axis(0));
        $this->chunk($document, 'Plafond du parking.', 1, $this->axis(2));
        $this->chunk($document, 'Note sans rapport.', 2, $this->mix(0, 3));

        $context = (new AnswerContext($document->user, 'plafond repas', CreditReservation::factory()->for($document->user)->create()))
            ->withQueryVector($this->axis(0));
        $matches = app(ChunkRetriever::class)->retrieve($context);

        $this->assertSame($both->id, $matches[0]->chunkId);
        $this->assertCount(3, $matches);
    }

    /**
     * @param  list<float>  $embedding
     */
    private function chunk(Document $document, string $content, int $position, array $embedding): DocumentChunk
    {
        return DocumentChunk::factory()->for($document)->create(['content' => $content, 'position' => $position, 'embedding' => $embedding]);
    }

    /**
     * @return list<float>
     */
    private function axis(int $axis): array
    {
        $vector = array_fill(0, (int) config('ai.embeddings.dim'), 0.0);
        $vector[$axis] = 1.0;

        return $vector;
    }

    /**
     * @return list<float>
     */
    private function mix(int $first, int $second): array
    {
        $vector = array_fill(0, (int) config('ai.embeddings.dim'), 0.0);
        $vector[$first] = M_SQRT1_2;
        $vector[$second] = M_SQRT1_2;

        return $vector;
    }
}
