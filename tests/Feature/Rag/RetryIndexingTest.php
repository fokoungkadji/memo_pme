<?php

namespace Tests\Feature\Rag;

use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Jobs\StartDocumentIndexing;
use App\Livewire\Documents\ShowDocument;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class RetryIndexingTest extends TestCase
{
    use RefreshDatabase;

    private function failedDocument(User $user): Document
    {
        return Document::factory()->for($user)->create([
            'indexing_status' => IndexingStatus::Failed,
            'indexing_failure' => IndexingFailure::AiUnavailable,
        ]);
    }

    public function test_the_owner_restarts_the_indexing_of_a_failed_document(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = $this->failedDocument($user);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('retryIndexing')
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame(IndexingStatus::Processing, $document->indexing_status);
        $this->assertNull($document->indexing_failure);
        $this->assertNotNull($document->indexing_run);
        Queue::assertPushed(StartDocumentIndexing::class, fn (StartDocumentIndexing $job): bool => $job->documentId === $document->id && $job->run === $document->indexing_run);
    }

    public function test_a_retry_is_written_to_the_activity_log_with_the_document(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = $this->failedDocument($user);

        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id])->call('retryIndexing');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'document.indexing_retried',
            'subject_type' => 'document',
            'subject_id' => $document->id,
            'subject_label' => $document->title,
        ]);
    }

    public function test_a_retry_that_restarts_nothing_is_not_logged(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['indexing_status' => IndexingStatus::Completed, 'indexed_at' => now()]);

        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id])->call('retryIndexing');

        $this->assertDatabaseMissing('activity_logs', ['action' => 'document.indexing_retried']);
    }

    public function test_a_queue_that_refuses_the_job_leaves_the_retry_button_available(): void
    {
        $user = User::factory()->create();
        $document = $this->failedDocument($user);
        config(['queue.default' => 'inexistante']);
        Exceptions::fake();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('retryIndexing');

        $document->refresh();
        $this->assertSame(IndexingStatus::Failed, $document->indexing_status);
        $this->assertSame(IndexingFailure::AiUnavailable, $document->indexing_failure);
        $this->assertNull($document->indexing_run);
        Exceptions::assertReported(InvalidArgumentException::class);
    }

    public function test_the_page_shows_the_progress_of_a_running_indexing(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 16,
            'indexing_total' => 72,
        ]);

        $this->actingAs($user)->get(route('documents.show', $document))
            ->assertOk()
            ->assertSee('16 / 72 morceaux')
            ->assertSee('wire:poll.3s', false);
    }

    public function test_another_account_gets_a_404_even_for_an_administrator(): void
    {
        Queue::fake();
        $document = $this->failedDocument(User::factory()->create());

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $other) {
            Livewire::actingAs($other)
                ->test(ShowDocument::class, ['document' => $document->id])
                ->assertNotFound();
        }

        $this->assertSame(IndexingStatus::Failed, $document->refresh()->indexing_status);
        Queue::assertNothingPushed();
    }

    public function test_a_forged_retry_after_losing_access_is_refused(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $document = $this->failedDocument($owner);
        $component = Livewire::actingAs($owner)->test(ShowDocument::class, ['document' => $document->id]);

        $owner->forceFill(['is_active' => false])->save();

        $component->call('retryIndexing')->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_a_document_that_did_not_fail_is_not_restarted(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['indexing_status' => IndexingStatus::Processing]);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('retryIndexing');

        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
        Queue::assertNothingPushed();
    }

    public function test_the_clicks_are_limited(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $document = $this->failedDocument($user);
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        foreach (range(1, (int) config('documents.indexing.retries_per_minute')) as $click) {
            $component->call('retryIndexing')->assertHasNoErrors();
            $document->forceFill(['indexing_status' => IndexingStatus::Failed])->save();
        }

        $component->call('retryIndexing')->assertHasErrors('indexing');
    }

    public function test_the_page_shows_the_failure_and_the_retry_button_only_when_it_failed(): void
    {
        $user = User::factory()->create();
        $failed = $this->failedDocument($user);
        $fine = Document::factory()->for($user)->create();

        $this->actingAs($user)->get(route('documents.show', $failed))
            ->assertOk()
            ->assertSee(IndexingFailure::AiUnavailable->message())
            ->assertSee('retryIndexing', false);

        $this->actingAs($user)->get(route('documents.show', $fine))
            ->assertOk()
            ->assertDontSee('retryIndexing', false);
    }
}
