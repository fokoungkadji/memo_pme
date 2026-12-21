<?php

namespace Tests\Feature\Documents;

use App\Livewire\Documents\ShowDocument;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ShowDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_sees_the_details_of_their_document(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([
            'title' => 'Contrat de maintenance',
            'description' => 'Signé en janvier',
            'original_name' => 'contrat-2026.pdf',
        ]);

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertSee('Contrat de maintenance')
            ->assertSee('Signé en janvier')
            ->assertSee('contrat-2026.pdf')
            ->assertSee(route('documents.download', $document));
    }

    public function test_another_user_cannot_see_the_document(): void
    {
        $document = Document::factory()->create(['title' => 'Secret']);

        $this->actingAs(User::factory()->create())
            ->get(route('documents.show', $document))
            ->assertForbidden()
            ->assertDontSee('Secret');
    }

    public function test_an_unknown_document_gives_a_not_found_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/documents/999999')
            ->assertNotFound();
    }

    public function test_the_owner_can_update_the_title_and_description(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document])
            ->set('title', '  Nouveau titre  ')
            ->set('description', 'Nouvelle description')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Les informations du document ont été enregistrées.');

        $document->refresh();
        $this->assertSame('Nouveau titre', $document->title);
        $this->assertSame('Nouvelle description', $document->description);
    }

    public function test_an_empty_description_is_stored_as_null(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document])
            ->set('description', '   ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($document->refresh()->description);
    }

    public function test_the_title_is_required(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Avant']);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document])
            ->set('title', '')
            ->call('save')
            ->assertHasErrors(['title' => 'required']);

        $this->assertSame('Avant', $document->refresh()->title);
    }

    public function test_the_document_identifier_cannot_be_changed_from_the_browser(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();
        $other = Document::factory()->create(['title' => 'Avant']);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document])
            ->set('documentId', $other->id);
    }

    public function test_an_admin_can_view_but_not_edit_the_document_of_another_user(): void
    {
        $document = Document::factory()->create(['title' => 'Avant']);
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(ShowDocument::class, ['document' => $document])
            ->assertOk()
            ->assertSee('Avant')
            ->assertDontSee('Enregistrer')
            ->set('title', 'Piraté')
            ->call('save')
            ->assertForbidden();

        $this->assertSame('Avant', $document->refresh()->title);
    }

    public function test_access_is_checked_again_on_each_action(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Avant']);
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document]);

        $user->forceFill(['is_active' => false])->save();

        $component->call('save')->assertForbidden();
        $this->assertSame('Avant', $document->refresh()->title);
    }

    public function test_a_simple_refresh_checks_access_again(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Secret']);
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document]);

        $user->forceFill(['is_active' => false])->save();

        $component->set('description', 'sans action')->assertForbidden();
    }
}
