<?php

namespace Tests\Feature\Documents;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Livewire\Documents\ShowDocument;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class DeleteDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
    }

    public function test_the_owner_can_delete_their_document(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('delete')
            ->assertRedirect(route('documents.index'));

        $this->assertModelMissing($document);
        Storage::disk('documents')->assertMissing($document->file_path);
    }

    public function test_the_chunks_of_the_document_are_deleted_too(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user);
        DocumentChunk::factory()->for($document)->create(['user_id' => $user->id]);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('delete');

        $this->assertSame(0, DocumentChunk::query()->count());
    }

    public function test_the_deletion_is_logged(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('delete');

        $log = ActivityLog::query()->sole();
        $this->assertSame(ActivityAction::DocumentDelete, $log->action);
        $this->assertSame($user->id, $log->user_id);
    }

    public function test_another_user_cannot_delete_the_document(): void
    {
        $document = $this->storedDocumentFor(User::factory()->create());

        Livewire::actingAs(User::factory()->create())
            ->test(ShowDocument::class, ['document' => $document->id])
            ->assertNotFound();

        $this->assertModelExists($document);
        Storage::disk('documents')->assertExists($document->file_path);
        $this->assertSame(0, ActivityLog::query()->count());
    }

    public function test_an_inactive_owner_cannot_delete_their_document(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user);
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        $user->forceFill(['is_active' => false])->save();

        $component->call('delete')->assertForbidden();
        $this->assertModelExists($document);
    }

    public function test_an_admin_cannot_delete_the_document_of_another_user_from_the_documents_pages(): void
    {
        $document = $this->storedDocumentFor(User::factory()->create());

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(ShowDocument::class, ['document' => $document->id])
            ->assertNotFound();

        $this->assertModelExists($document);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_deleting_a_document_that_changed_owner_gives_a_not_found_error(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user);
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        $document->forceFill(['user_id' => User::factory()->create()->id])->save();

        $component->call('delete')->assertNotFound();
        $this->assertModelExists($document);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    public function test_the_document_is_deleted_even_if_its_file_is_already_missing(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('delete')
            ->assertRedirect(route('documents.index'));

        $this->assertModelMissing($document);
    }

    public function test_a_storage_failure_does_not_block_the_deletion(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['file_path' => 'mien.pdf']);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('delete')->once()->with(['mien.pdf'])->andThrow(new RuntimeException('Stockage indisponible'));
        Storage::shouldReceive('disk')->with('documents')->andReturn($disk);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('delete')
            ->assertRedirect(route('documents.index'));

        $this->assertModelMissing($document);
    }

    private function storedDocumentFor(User $user): Document
    {
        $document = Document::factory()->for($user)->create();
        Storage::disk('documents')->put($document->file_path, 'contenu');

        return $document;
    }

    public function test_the_deletion_log_keeps_the_title_of_the_deleted_document(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user);
        $document->forceFill(['title' => 'Bilan annuel'])->save();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('delete');

        $log = ActivityLog::query()->sole();
        $this->assertSame(ActivitySubject::Document, $log->subject_type);
        $this->assertSame($document->id, $log->subject_id);
        $this->assertSame('Bilan annuel', $log->subject_label);
    }
}
