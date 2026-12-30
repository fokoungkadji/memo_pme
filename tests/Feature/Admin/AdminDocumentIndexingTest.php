<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Jobs\StartDocumentIndexing;
use App\Livewire\Admin\DocumentIndex;
use App\Livewire\Admin\ShowDocument;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDocumentIndexingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->admin = User::factory()->admin()->create();
    }

    private function failedDocument(): Document
    {
        return Document::factory()->create([
            'indexing_status' => IndexingStatus::Failed,
            'indexing_failure' => IndexingFailure::AiUnavailable,
        ]);
    }

    public function test_the_list_shows_the_indexing_status_and_the_chunk_count_of_each_document(): void
    {
        $document = Document::factory()->indexed()->create(['title' => 'Contrat de bail']);
        DocumentChunk::factory()->for($document)->count(3)->create();

        Livewire::actingAs($this->admin)
            ->test(DocumentIndex::class)
            ->assertSee('Contrat de bail')
            ->assertSee('Terminée')
            ->assertSeeInOrder(['Passages', '3']);
    }

    public function test_the_list_can_be_filtered_on_indexing_failures(): void
    {
        $this->failedDocument()->update(['title' => 'Document en échec']);
        Document::factory()->indexed()->create(['title' => 'Document sain']);

        Livewire::actingAs($this->admin)
            ->test(DocumentIndex::class)
            ->set('indexing', 'failed')
            ->assertSee('Document en échec')
            ->assertDontSee('Document sain')
            ->set('indexing', 'valeur inconnue')
            ->assertSee('Document en échec')
            ->assertSee('Document sain');
    }

    public function test_the_detail_shows_the_chunk_count_and_the_failure(): void
    {
        $document = $this->failedDocument();
        DocumentChunk::factory()->for($document)->count(2)->create();

        Livewire::actingAs($this->admin)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->assertSee('Préparation de la recherche')
            ->assertSee('Échec')
            ->assertSee(IndexingFailure::AiUnavailable->message())
            ->assertSee('Relancer la préparation');
    }

    public function test_an_admin_restarts_the_indexing_of_a_failed_document_and_it_is_logged(): void
    {
        $document = $this->failedDocument();

        Livewire::actingAs($this->admin)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('reindex')
            ->assertSee('La préparation de la recherche a été relancée pour ce document.')
            ->assertDontSee('Relancer la préparation');

        Queue::assertPushed(StartDocumentIndexing::class, fn (StartDocumentIndexing $job): bool => $job->documentId === $document->id);
        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'action' => ActivityAction::AdminDocumentReindexed->value,
            'subject_type' => 'document',
            'subject_id' => $document->id,
        ]);
    }

    public function test_an_admin_can_start_a_never_indexed_document(): void
    {
        $document = Document::factory()->create();

        Livewire::actingAs($this->admin)->test(ShowDocument::class, ['document' => $document->id])->call('reindex');

        Queue::assertPushed(StartDocumentIndexing::class);
    }

    public function test_an_indexed_document_is_refused_and_nothing_is_logged(): void
    {
        $document = Document::factory()->indexed()->create();

        Livewire::actingAs($this->admin)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->assertDontSee('Relancer la préparation')
            ->call('reindex')
            ->assertHasErrors('action');

        Queue::assertNothingPushed();
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminDocumentReindexed)->count());
    }

    public function test_a_document_that_is_not_extracted_cannot_be_restarted(): void
    {
        $document = Document::factory()->pending()->create();

        Livewire::actingAs($this->admin)->test(ShowDocument::class, ['document' => $document->id])->call('reindex')->assertHasErrors('action');

        Queue::assertNothingPushed();
    }

    public function test_a_regular_user_cannot_open_the_page_nor_restart_an_indexing(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([
            'indexing_status' => IndexingStatus::Failed,
            'indexing_failure' => IndexingFailure::Unknown,
        ]);

        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id])->assertForbidden();
        $this->actingAs($user)->get(route('admin.documents.show', $document))->assertForbidden();

        Queue::assertNothingPushed();
        $this->assertSame(IndexingStatus::Failed, $document->refresh()->indexing_status);
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminDocumentReindexed)->count());
    }

    public function test_the_admin_loses_the_right_when_the_account_is_deactivated_between_two_requests(): void
    {
        $document = $this->failedDocument();
        $component = Livewire::actingAs($this->admin)->test(ShowDocument::class, ['document' => $document->id]);

        DB::table('users')->where('id', $this->admin->id)->update(['is_active' => false]);
        $this->admin->refresh();

        $component->call('reindex')->assertForbidden();
        Queue::assertNothingPushed();
    }

    public function test_the_admin_action_is_rate_limited(): void
    {
        $document = $this->failedDocument();
        $component = Livewire::actingAs($this->admin)->test(ShowDocument::class, ['document' => $document->id]);

        for ($i = 0; $i < 40; $i++) {
            $component->call('reindex');
        }

        $component->assertHasErrors('action');
        Queue::assertPushed(StartDocumentIndexing::class, 1);
    }
}
