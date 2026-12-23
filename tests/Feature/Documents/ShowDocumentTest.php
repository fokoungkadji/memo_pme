<?php

namespace Tests\Feature\Documents;

use App\Livewire\Documents\ShowDocument;
use App\Models\Document;
use App\Models\User;
use App\Support\ByteSize;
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

    public function test_the_detail_page_shows_the_file_size(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['size_bytes' => 2_621_440]);

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertSeeInOrder(['Taille', ByteSize::format(2_621_440)]);
    }

    public function test_another_user_gets_a_not_found_page_for_the_document(): void
    {
        $document = Document::factory()->create(['title' => 'Secret']);

        $this->actingAs(User::factory()->create())
            ->get(route('documents.show', $document))
            ->assertNotFound()
            ->assertDontSee('Secret');
    }

    public function test_the_document_of_another_user_cannot_be_told_apart_from_a_missing_one(): void
    {
        $document = Document::factory()->create();
        $user = User::factory()->create();

        $forbidden = $this->actingAs($user)->get(route('documents.show', $document));
        $missing = $this->actingAs($user)->get('/documents/'.($document->id + 1000));

        $forbidden->assertNotFound();
        $missing->assertNotFound();
        $this->assertSame($this->withoutNonce($missing->getContent()), $this->withoutNonce($forbidden->getContent()));
    }

    public function test_an_admin_gets_a_not_found_page_for_the_document_of_another_user(): void
    {
        $document = Document::factory()->create(['title' => 'Secret']);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('documents.show', $document))
            ->assertNotFound()
            ->assertDontSee('Secret');
    }

    public function test_an_action_on_a_document_that_changed_owner_gives_a_not_found_error(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Avant']);
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        $document->forceFill(['user_id' => User::factory()->create()->id])->save();

        $component->call('save')->assertNotFound();
        $this->assertSame('Avant', $document->refresh()->title);
    }

    public function test_an_unknown_document_gives_a_not_found_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/documents/999999')
            ->assertNotFound();
    }

    public function test_an_identifier_too_large_for_an_integer_gives_a_not_found_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/documents/99999999999999999999999')
            ->assertNotFound();
    }

    public function test_the_owner_can_update_the_title_and_description(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('title', '  Nouveau titre  ')
            ->set('description', 'Nouvelle description')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Les informations du document ont été enregistrées.');

        $document->refresh();
        $this->assertSame('Nouveau titre', $document->title);
        $this->assertSame('Nouvelle description', $document->description);
    }

    public function test_the_browser_tab_title_follows_the_new_title(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Avant']);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('title', '  Nouveau titre  ')
            ->call('save')
            ->assertDispatched('page-title-updated', title: 'Nouveau titre');

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertSee('<title>Nouveau titre — '.config('app.name').'</title>', false)
            ->assertSee('<meta name="application-name" content="'.e(config('app.name')).'">', false);
    }

    public function test_the_browser_tab_title_is_kept_when_the_new_title_is_refused(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Avant']);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('title', '')
            ->call('save')
            ->assertNotDispatched('page-title-updated');
    }

    public function test_an_empty_description_is_stored_as_null(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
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
            ->test(ShowDocument::class, ['document' => $document->id])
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
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('documentId', $other->id);
    }

    public function test_access_is_checked_again_on_each_action(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Avant']);
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        $user->forceFill(['is_active' => false])->save();

        $component->call('save')->assertForbidden();
        $this->assertSame('Avant', $document->refresh()->title);
    }

    public function test_a_simple_refresh_checks_access_again(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Secret']);
        $component = Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id]);

        $user->forceFill(['is_active' => false])->save();

        $component->set('description', 'sans action')->assertForbidden();
    }

    /**
     * Le nonce de la CSP change à chaque réponse : on le retire pour comparer deux pages.
     */
    private function withoutNonce(string|false $html): string
    {
        return (string) preg_replace('/nonce="[^"]*"/', 'nonce=""', (string) $html);
    }
}
