<?php

namespace Tests\Feature\Rag;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Enums\SourceAvailability;
use App\Events\DocumentTextExtracted;
use App\Jobs\EmbedDocumentChunks;
use App\Jobs\StartDocumentIndexing;
use App\Livewire\Documents\UploadDocument;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\User;
use App\Services\CreditService;
use App\Services\Rag\DocumentIndexer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Documents\UsesDocumentFixtures;

class DocumentIndexingTest extends IndexingTestCase
{
    use UsesDocumentFixtures;

    public function test_a_document_is_indexed_once_its_text_is_extracted(): void
    {
        Storage::fake('documents');
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('rapport.docx'))
            ->set('title', 'Rapport')
            ->call('save');

        $document = $user->documents()->sole();
        $this->assertSame(IndexingStatus::Completed, $document->indexing_status);
        $this->assertGreaterThan(0, $document->chunks()->count());
        $this->assertSame($document->chunks()->count(), $document->indexing_total);
        $this->assertSame($document->indexing_total, $document->indexing_processed);
        $this->assertNotNull($document->indexed_at);
        $this->assertNull($document->indexing_run);
        $this->assertSame(0, DB::table('document_chunk_drafts')->count());
    }

    public function test_chunks_keep_their_exact_text_position_and_context(): void
    {
        $text = $this->longText();
        $document = $this->documentWithText($text);

        DocumentTextExtracted::dispatch($document);

        $chunks = $document->chunks()->orderBy('position')->get();
        $this->assertGreaterThan(2, $chunks->count());

        foreach ($chunks as $position => $chunk) {
            $this->assertSame($position, $chunk->position);
            $this->assertSame($chunk->content, mb_substr($text, $chunk->start_offset, $chunk->end_offset - $chunk->start_offset));
            $this->assertSame('fake-embed', $chunk->embedding_model);
            $this->assertSame($document->user_id, $chunk->user_id);
        }

        $this->assertStringStartsWith('ARTICLE', (string) $chunks->last()->section);
    }

    public function test_the_stored_vector_is_the_one_the_model_computed(): void
    {
        $document = $this->documentWithText();

        DocumentTextExtracted::dispatch($document);

        $chunk = $document->chunks()->orderBy('position')->firstOrFail();
        $sent = collect($this->embeddings->calls())->flatten()->first(fn (string $text): bool => str_contains($text, $chunk->content));
        $expected = $this->embeddings->embed($sent)->first();

        $stored = json_decode((string) DB::table('document_chunks')->where('id', $chunk->id)->selectRaw('VEC_ToText(embedding) as vec')->value('vec'), true);

        $this->assertCount(768, $stored);
        // MariaDB garde des flottants sur 32 bits.
        foreach ($expected as $index => $value) {
            $this->assertEqualsWithDelta($value, $stored[$index], 1e-6);
        }
    }

    public function test_the_task_prefix_and_the_context_are_sent_but_never_stored(): void
    {
        $document = $this->documentWithText();

        DocumentTextExtracted::dispatch($document);

        $sent = collect($this->embeddings->calls())->flatten();
        $this->assertCount($document->chunks()->count(), $sent);
        $sent->each(fn (string $text) => $this->assertStringStartsWith('search_document: ', $text));
        $this->assertTrue($sent->contains(fn (string $text): bool => str_contains($text, "ARTICLE 3 : OBLIGATIONS\nLe prestataire")));

        $document->chunks->each(function (DocumentChunk $chunk): void {
            $this->assertStringNotContainsString('search_document', $chunk->content);
        });
    }

    public function test_the_prefix_can_be_changed_or_removed_in_the_configuration(): void
    {
        config(['ai.embeddings.document_prefix' => '']);
        $document = $this->documentWithText('Un texte court sans titre.');

        DocumentTextExtracted::dispatch($document);

        $this->assertSame([['Un texte court sans titre.']], $this->embeddings->calls());
    }

    public function test_embeddings_are_computed_by_small_batches_and_progress_follows(): void
    {
        Queue::fake();
        $document = $this->documentWithText();

        $start = new StartDocumentIndexing($document->id);
        $this->app->call([$start, 'handle']);

        $document->refresh();
        $total = DB::table('document_chunk_drafts')->count();
        $this->assertSame(IndexingStatus::Processing, $document->indexing_status);
        $this->assertSame($total, $document->indexing_total);
        $this->assertSame(0, $document->indexing_processed);
        Queue::assertPushed(EmbedDocumentChunks::class, 1);

        $first = new EmbedDocumentChunks($document->id, $start->run);
        $this->app->call([$first, 'handle']);

        $this->assertSame(2, $document->refresh()->indexing_processed);
        $this->assertSame(0, $document->chunks()->count(), 'La recherche ne voit rien avant la fin.');
        Queue::assertPushed(EmbedDocumentChunks::class, 2);
        $this->assertCount(1, $this->embeddings->calls());
        $this->assertCount(2, $this->embeddings->calls()[0]);
    }

    public function test_indexing_jobs_go_to_the_configured_queue(): void
    {
        Queue::fake();
        config(['ai.rag.index_queue' => 'indexing']);
        $document = $this->documentWithText();

        DocumentTextExtracted::dispatch($document);

        Queue::assertPushedOn('indexing', StartDocumentIndexing::class);
    }

    public function test_the_default_queue_is_used_when_none_is_configured(): void
    {
        $this->assertSame('default', config('ai.rag.index_queue'));
    }

    public function test_indexing_again_leaves_no_duplicate_and_keeps_the_chunks_of_an_unchanged_text(): void
    {
        $document = $this->documentWithText();
        DocumentTextExtracted::dispatch($document);
        $firstIds = $document->chunks()->orderBy('position')->pluck('id')->all();

        DocumentTextExtracted::dispatch($document);

        $this->assertSame($firstIds, $document->chunks()->orderBy('position')->pluck('id')->all());
        $this->assertSame(count($firstIds), $document->chunks()->distinct()->count('position'));
        $this->assertSame(IndexingStatus::Completed, $document->refresh()->indexing_status);
        $this->assertSame(0, DB::table('document_chunk_drafts')->count());
    }

    public function test_a_new_embedding_model_replaces_the_vectors_and_the_model_name(): void
    {
        $document = $this->documentWithText();
        DocumentTextExtracted::dispatch($document);
        $before = (string) DB::table('document_chunks')->where('document_id', $document->id)->where('position', 0)->selectRaw('VEC_ToText(embedding) as vec')->value('vec');

        $this->app->instance(EmbeddingGenerator::class, new FakeEmbeddingGenerator(768, 'fake-embed-2'));
        config(['ai.embeddings.document_prefix' => 'autre:']);
        DocumentTextExtracted::dispatch($document);

        $this->assertSame(['fake-embed-2'], $document->chunks()->distinct()->pluck('embedding_model')->all());
        $after = (string) DB::table('document_chunks')->where('document_id', $document->id)->where('position', 0)->selectRaw('VEC_ToText(embedding) as vec')->value('vec');
        $this->assertNotSame($before, $after);
    }

    public function test_the_sources_of_old_answers_survive_a_reindexation_of_the_same_text(): void
    {
        $document = $this->documentWithText();
        DocumentTextExtracted::dispatch($document);
        $chunk = $document->chunks()->orderBy('position')->skip(2)->firstOrFail();
        $answer = Message::factory()->assistant()->create();
        MessageSource::factory()->for($answer, 'message')->forChunk($chunk)->create(['score' => 0.9]);

        DocumentTextExtracted::dispatch($document);

        $this->assertSame([$chunk->id], $answer->sources()->pluck('document_chunk_id')->all());
    }

    public function test_a_changed_text_replaces_only_the_chunks_that_changed_and_drops_the_surplus(): void
    {
        $document = $this->documentWithText();
        DocumentTextExtracted::dispatch($document);
        $chunks = $document->chunks()->orderBy('position')->get();
        $count = $chunks->count();
        $kept = $chunks->first();
        // Le morceau coupé en deux par la troncature du texte (à 1 500 caractères) change forcément.
        $changed = $chunks->first(fn (DocumentChunk $chunk): bool => $chunk->start_offset < 1500 && $chunk->end_offset > 1500);
        $this->assertNotNull($changed);
        $answer = Message::factory()->assistant()->create();
        MessageSource::factory()->for($answer, 'message')->forChunk($kept)->create(['citation_number' => 1]);
        MessageSource::factory()->for($answer, 'message')->forChunk($changed)->create(['citation_number' => 2, 'document_title' => 'Titre au moment de la réponse']);

        $document->forceFill(['extracted_text' => mb_substr((string) $document->extracted_text, 0, 1500)])->save();
        DocumentTextExtracted::dispatch($document);

        $fresh = $document->chunks()->orderBy('position')->get();
        $this->assertLessThan($count, $fresh->count());
        $this->assertSame($fresh->count(), $document->refresh()->indexing_total);
        $this->assertSame(0, $fresh->first()->position);
        $this->assertSame($kept->id, $fresh->first()->id, 'Le premier morceau est identique : il garde son identifiant.');
        $text = (string) $document->extracted_text;
        $fresh->each(fn (DocumentChunk $chunk) => $this->assertSame($chunk->content, mb_substr($text, $chunk->start_offset, $chunk->end_offset - $chunk->start_offset)));
        $this->assertTrue($answer->sources()->where('document_chunk_id', $kept->id)->exists());
        $this->assertFalse($answer->sources()->where('document_chunk_id', $changed->id)->exists(), 'Le morceau modifié est remplacé.');
        $replaced = $answer->sources()->where('citation_number', 2)->firstOrFail();
        $this->assertNull($replaced->document_chunk_id);
        $this->assertSame($document->id, $replaced->document_id, 'Le document existe encore : seul le passage a changé.');
        $this->assertSame('Titre au moment de la réponse', $replaced->document_title);
        $this->assertSame(SourceAvailability::PassageChanged, $replaced->availability());
    }

    public function test_a_failure_in_the_middle_leaves_the_old_chunks_untouched(): void
    {
        $document = $this->documentWithText();
        DocumentTextExtracted::dispatch($document);
        $before = $document->chunks()->orderBy('position')->get(['id', 'content', 'embedding_model'])->toArray();

        $failing = new FailingEmbeddings($this->embeddings, failOnCall: 2);
        $this->app->instance(EmbeddingGenerator::class, $failing);
        DocumentTextExtracted::dispatch($document);

        $document->refresh();
        $this->assertSame(IndexingStatus::Failed, $document->indexing_status);
        $this->assertSame(IndexingFailure::AiRejected, $document->indexing_failure);
        $this->assertSame($before, $document->chunks()->orderBy('position')->get(['id', 'content', 'embedding_model'])->toArray());
        $this->assertSame(0, DB::table('document_chunk_drafts')->count());
    }

    public function test_a_document_without_text_to_index_fails_with_a_simple_cause(): void
    {
        $document = $this->documentWithText("  \n  ");

        DocumentTextExtracted::dispatch($document);

        $document->refresh();
        $this->assertSame(IndexingStatus::Failed, $document->indexing_status);
        $this->assertSame(IndexingFailure::NoContent, $document->indexing_failure);
        $this->embeddings->assertNothingEmbedded();
    }

    public function test_a_document_whose_text_is_not_extracted_is_not_indexed(): void
    {
        $document = Document::factory()->pending()->create();

        StartDocumentIndexing::dispatch($document->id);

        $this->assertSame(IndexingStatus::Pending, $document->refresh()->indexing_status);
        $this->embeddings->assertNothingEmbedded();
    }

    public function test_a_document_already_being_indexed_is_not_started_twice(): void
    {
        Queue::fake();
        $document = $this->documentWithText();

        $this->app->call([new StartDocumentIndexing($document->id), 'handle']);
        $this->app->call([new StartDocumentIndexing($document->id), 'handle']);

        Queue::assertPushed(EmbedDocumentChunks::class, 1);
    }

    public function test_a_publication_that_finds_missing_vectors_queues_one_more_batch(): void
    {
        Queue::fake();
        $document = $this->documentWithText();
        $indexer = $this->mock(DocumentIndexer::class);
        $indexer->shouldReceive('embedBatch')->once()->andReturn(0);
        $indexer->shouldReceive('publish')->once()->andReturn(false);

        $this->app->call([new EmbedDocumentChunks($document->id, 'run-1'), 'handle']);

        Queue::assertPushed(EmbedDocumentChunks::class, fn (EmbedDocumentChunks $job): bool => $job->run === 'run-1');
    }

    public function test_a_stale_publication_stops_without_queuing_anything(): void
    {
        Queue::fake();
        $document = $this->documentWithText();
        $indexer = $this->mock(DocumentIndexer::class);
        $indexer->shouldReceive('embedBatch')->once()->andReturn(0);
        $indexer->shouldReceive('publish')->once()->andReturn(null);

        $this->app->call([new EmbedDocumentChunks($document->id, 'run-1'), 'handle']);

        Queue::assertNothingPushed();
    }

    public function test_indexing_a_missing_document_stops_quietly(): void
    {
        StartDocumentIndexing::dispatch(999_999);
        EmbedDocumentChunks::dispatch(999_999, 'unknown-run');

        $this->embeddings->assertNothingEmbedded();
        $this->assertSame(0, DB::table('document_chunks')->count());
    }

    public function test_a_document_deleted_during_the_computation_stops_the_work_without_error(): void
    {
        $document = $this->documentWithText();
        $deleting = new FailingEmbeddings($this->embeddings, onCall: 1, action: fn () => Document::query()->whereKey($document->id)->delete());
        $this->app->instance(EmbeddingGenerator::class, $deleting);

        DocumentTextExtracted::dispatch($document);

        $this->assertSame(1, $deleting->callCount());
        $this->assertSame(0, DB::table('document_chunks')->count());
        $this->assertSame(0, DB::table('document_chunk_drafts')->count());
    }

    public function test_a_delayed_job_of_an_abandoned_run_does_nothing(): void
    {
        Queue::fake();
        $document = $this->documentWithText();
        $old = new StartDocumentIndexing($document->id);
        $this->app->call([$old, 'handle']);
        $this->app->make(DocumentIndexer::class)->fail($document->id, $old->run, IndexingFailure::Timeout);
        $new = new StartDocumentIndexing($document->id);
        $this->app->call([$new, 'handle']);

        $this->app->call([new EmbedDocumentChunks($document->id, $old->run), 'handle']);

        $this->embeddings->assertNothingEmbedded();
        $this->assertSame($new->run, $document->refresh()->indexing_run);
        $this->assertSame(0, $document->indexing_processed);
    }

    public function test_indexing_consumes_no_request_of_the_user(): void
    {
        $user = User::factory()->create()->refresh();
        $before = $user->only(['credits_balance', 'free_requests_left']);
        $this->mock(CreditService::class)->shouldNotReceive('consumeRequest', 'refundRequest', 'addCredits');
        $document = $this->documentWithText(user: $user);

        DocumentTextExtracted::dispatch($document);

        $this->assertSame(IndexingStatus::Completed, $document->refresh()->indexing_status);
        $this->assertSame($before, $user->refresh()->only(['credits_balance', 'free_requests_left']));
        $this->assertSame(0, DB::table('ai_requests')->count());
    }

    public function test_vectors_are_saved_with_bound_parameters(): void
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if (str_contains($query->sql, 'VEC_FromText')) {
                $queries[] = $query;
            }
        });
        $document = $this->documentWithText();

        DocumentTextExtracted::dispatch($document);

        $this->assertNotEmpty($queries);

        foreach ($queries as $query) {
            $this->assertStringContainsString('VEC_FromText(?)', $query->sql);
            $this->assertDoesNotMatchRegularExpression('/\d\.\d/', $query->sql);
            $this->assertIsArray(json_decode($query->bindings[0], true));
        }
    }
}
