<?php

namespace Tests\Feature\Documents;

use App\Livewire\Documents\ShowDocument;
use App\Models\Document;
use App\Models\User;
use App\Support\ByteSize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_the_page_shows_the_date_found_in_the_text(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['detected_date' => '2026-03-09']);

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertOk()
            ->assertSeeInOrder(['Date du document', '9 mars 2026', __('documents.date.sources.text')]);
    }

    public function test_the_date_entered_by_the_user_wins_over_the_date_found_in_the_text(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['detected_date' => '2026-03-09', 'user_date' => '2025-12-01']);

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertSeeInOrder(['Date du document', '1er décembre 2025', __('documents.date.sources.user')])
            // La date trouvée reste indiquée dans l'aide du champ, pour pouvoir y revenir.
            ->assertSee(__('documents.date.found_hint', ['date' => '9 mars 2026']));
    }

    public function test_without_any_date_the_upload_day_is_used_and_said(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['created_at' => '2026-12-24 10:00:00']);

        $this->actingAs($user)
            ->get(route('documents.show', $document))
            ->assertSeeInOrder(['Date du document', '24 décembre 2026', __('documents.date.sources.upload')]);
    }

    public function test_the_date_field_starts_with_the_date_entered_by_the_user_only(): void
    {
        $user = User::factory()->create();
        $found = Document::factory()->for($user)->create(['detected_date' => '2026-03-09']);
        $entered = Document::factory()->for($user)->create(['detected_date' => '2026-03-09', 'user_date' => '2025-12-01']);

        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $found->id])->assertSet('documentDate', '');
        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $entered->id])->assertSet('documentDate', '2025-12-01');
    }

    public function test_the_owner_can_enter_the_date_of_the_document(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['detected_date' => '2026-03-09']);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('documentDate', '2025-12-01')
            ->call('save')
            ->assertHasNoErrors();

        $document->refresh();
        $this->assertSame('2025-12-01', $document->user_date?->toDateString());
        $this->assertSame('2026-03-09', $document->detected_date?->toDateString());
    }

    public function test_clearing_the_date_goes_back_to_the_date_found_in_the_text(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['detected_date' => '2026-03-09', 'user_date' => '2025-12-01']);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('documentDate', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($document->refresh()->user_date);
        $this->assertSame('2026-03-09', $document->documentDate()?->date->toDateString());
    }

    public function test_saving_the_title_keeps_the_date_entered_by_the_user(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['user_date' => '2025-12-01']);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('title', 'Autre titre')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('2025-12-01', $document->refresh()->user_date?->toDateString());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidDates(): array
    {
        return [
            'format inconnu' => ['09/03/2026'],
            'date impossible' => ['2026-02-31'],
            'texte' => ['hier'],
            'trop ancienne' => ['1989-12-31'],
            'plus d\'un an dans le futur' => ['2028-01-01'],
        ];
    }

    #[DataProvider('invalidDates')]
    public function test_an_invalid_date_is_refused(string $date): void
    {
        $this->travelTo('2026-12-25 12:00:00');
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['user_date' => '2025-12-01']);

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('documentDate', $date)
            ->call('save')
            ->assertHasErrors('documentDate');

        $this->assertSame('2025-12-01', $document->refresh()->user_date?->toDateString());
    }
}
