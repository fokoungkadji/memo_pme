<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Enums\DocumentType;
use App\Livewire\Admin\DocumentIndex;
use App\Livewire\Admin\ShowDocument;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_the_list_shows_the_documents_of_every_user_with_their_owner(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Martin']);
        $bruno = User::factory()->create(['name' => 'Bruno Petit']);
        $contract = Document::factory()->for($alice)->create(['title' => 'Contrat de bail']);
        Document::factory()->for($bruno)->create(['title' => 'Devis toiture']);

        Livewire::actingAs($this->admin)
            ->test(DocumentIndex::class)
            ->assertSee('Contrat de bail')
            ->assertSee('Alice Martin')
            ->assertSee('Devis toiture')
            ->assertSee('Bruno Petit')
            ->assertSee(route('admin.documents.show', $contract), false);
    }

    public function test_it_searches_by_title_or_by_owner(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.com']);
        $bruno = User::factory()->create(['name' => 'Bruno Petit', 'email' => 'bruno@example.com']);
        Document::factory()->for($alice)->create(['title' => 'Contrat de bail']);
        Document::factory()->for($bruno)->create(['title' => 'Devis toiture']);

        Livewire::actingAs($this->admin)
            ->test(DocumentIndex::class)
            ->set('search', 'devis')
            ->assertSee('Devis toiture')
            ->assertDontSee('Contrat de bail')
            ->set('search', 'alice@')
            ->assertSee('Contrat de bail')
            ->assertDontSee('Devis toiture');
    }

    public function test_a_search_that_looks_like_a_number_is_kept_as_typed_in_the_url(): void
    {
        Document::factory()->create(['title' => 'Tarifs 2.0']);
        Document::factory()->create(['title' => 'Tarifs 20']);

        $this->actingAs($this->admin)
            ->get(route('admin.documents.index', ['q' => '2.0']))
            ->assertOk()
            ->assertSee('Tarifs 2.0')
            ->assertDontSee('Tarifs 20');
    }

    public function test_it_filters_by_format_extraction_status_and_owner(): void
    {
        $alice = User::factory()->create();
        Document::factory()->for($alice)->create(['title' => 'Rapport PDF', 'type' => DocumentType::Pdf]);
        Document::factory()->failed()->create(['title' => 'Note illisible', 'type' => DocumentType::Txt]);

        Livewire::actingAs($this->admin)
            ->test(DocumentIndex::class)
            ->set('type', 'pdf')
            ->assertSee('Rapport PDF')
            ->assertDontSee('Note illisible')
            ->set('type', '')
            ->set('status', 'failed')
            ->assertSee('Note illisible')
            ->assertDontSee('Rapport PDF')
            ->set('status', '')
            ->set('owner', (string) $alice->id)
            ->assertSee('Rapport PDF')
            ->assertDontSee('Note illisible');
    }

    public function test_unknown_filter_values_are_ignored(): void
    {
        Document::factory()->create(['title' => 'Rapport annuel']);

        Livewire::actingAs($this->admin)
            ->test(DocumentIndex::class)
            ->set('type', 'exe')
            ->set('status', 'inconnu')
            ->set('owner', '1 OR 1=1')
            ->assertOk()
            ->assertSee('Rapport annuel');
    }

    public function test_the_detail_shows_the_metadata_the_owner_and_a_preview(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Martin']);
        $document = Document::factory()->for($alice)->create([
            'title' => 'Contrat de bail',
            'extracted_text' => "Article premier\nLe loyer est payable chaque mois.",
        ]);

        Livewire::actingAs($this->admin)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->assertSee('Contrat de bail')
            ->assertSee('Alice Martin')
            ->assertSee(route('admin.users.show', $alice), false)
            ->assertSee('Le loyer est payable chaque mois.');
    }

    public function test_viewing_the_document_of_another_user_is_logged_once(): void
    {
        $document = Document::factory()->create();

        $component = Livewire::actingAs($this->admin)->test(ShowDocument::class, ['document' => $document->id]);
        $component->call('$refresh');

        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::AdminDocumentViewed)->count());
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'action' => ActivityAction::AdminDocumentViewed->value,
            'subject_type' => 'document',
            'subject_id' => $document->id,
        ]);
    }

    public function test_viewing_their_own_document_is_not_logged(): void
    {
        $document = Document::factory()->for($this->admin)->create();

        Livewire::actingAs($this->admin)->test(ShowDocument::class, ['document' => $document->id]);

        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminDocumentViewed)->count());
    }

    public function test_an_admin_deletes_the_document_of_another_user(): void
    {
        $disk = Storage::fake('documents');
        $disk->put('fichier.pdf', 'contenu');
        $document = Document::factory()->create(['file_path' => 'fichier.pdf']);

        Livewire::actingAs($this->admin)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('delete')
            ->assertRedirect(route('admin.documents.index'));

        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        $disk->assertMissing('fichier.pdf');
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'action' => ActivityAction::AdminDocumentDeleted->value,
            'subject_type' => 'document',
            'subject_id' => $document->id,
        ]);
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::DocumentDelete)->count());
        $this->assertSame('Le document a été supprimé.', session('status'));
    }

    public function test_an_owner_deleting_their_document_is_still_logged_as_document_delete(): void
    {
        Storage::fake('documents');
        $document = Document::factory()->for($this->admin)->create();

        Livewire::actingAs($this->admin)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->call('delete');

        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::DocumentDelete)->count());
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminDocumentDeleted)->count());
    }

    public function test_deleting_a_document_already_deleted_gives_a_404(): void
    {
        $document = Document::factory()->create();
        $component = Livewire::actingAs($this->admin)->test(ShowDocument::class, ['document' => $document->id]);

        $document->delete();

        $component->call('delete')->assertNotFound();
    }

    public function test_the_regular_documents_page_still_hides_other_users_documents_from_an_admin(): void
    {
        $document = Document::factory()->create();

        $this->actingAs($this->admin)->get(route('documents.show', $document))->assertNotFound();
    }

    public function test_the_owner_filter_names_the_owner(): void
    {
        $owner = User::factory()->create(['name' => 'Alice Martin']);
        Document::factory()->for($owner)->create();

        Livewire::withQueryParams(['proprietaire' => (string) $owner->id])
            ->actingAs($this->admin)
            ->test(DocumentIndex::class)
            ->assertSee('Documents de')
            ->assertSee('Alice Martin')
            ->assertSee(route('admin.users.show', $owner), false)
            ->assertDontSee('compte n° '.$owner->id);
    }

    public function test_the_owner_filter_of_a_deleted_account_says_so(): void
    {
        Livewire::withQueryParams(['proprietaire' => '999'])
            ->actingAs($this->admin)
            ->test(DocumentIndex::class)
            ->assertSee('compte n° 999 (supprimé)');
    }

    public function test_the_back_link_of_a_document_is_44_pixels_high_on_small_screens(): void
    {
        $document = Document::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->assertSee('min-h-11 items-center gap-1.5 rounded-md text-sm lg:min-h-0', false);
    }
}
