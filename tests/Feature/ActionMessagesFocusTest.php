<?php

namespace Tests\Feature;

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Documents\ShowDocument;
use App\Livewire\Documents\UploadDocument;
use App\Livewire\Profile\ApiTokens;
use App\Livewire\Profile\UpdatePassword;
use App\Livewire\Profile\UpdateProfile;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Documents\UsesDocumentFixtures;
use Tests\TestCase;

/**
 * Après un envoi par bouton, le message qui en résulte reçoit le focus (<x-focus-notice>,
 * Alpine `focusOnShow`) au lieu de le laisser retomber sur <body> ; un message de retour
 * après redirection s'affiche sous le titre de la page, pas au-dessus.
 */
class ActionMessagesFocusTest extends TestCase
{
    use RefreshDatabase;
    use UsesDocumentFixtures;

    private const string FOCUS = 'x-data="focusOnShow" tabindex="-1"';

    private const string PASSWORD = 'Mot-de-passe-solide42';

    public function test_saving_the_profile_focuses_the_confirmation(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UpdateProfile::class)
            ->assertDontSeeHtml(self::FOCUS)
            ->set('name', 'Nouveau Nom')
            ->call('save')
            ->assertSeeHtml(self::FOCUS);
    }

    public function test_changing_the_password_focuses_the_confirmation(): void
    {
        Livewire::actingAs(User::factory()->create(['password' => self::PASSWORD]))
            ->test(UpdatePassword::class)
            ->set('current_password', self::PASSWORD)
            ->set('password', 'Nouveau-mot-de-passe-43')
            ->set('password_confirmation', 'Nouveau-mot-de-passe-43')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeHtml(self::FOCUS);
    }

    public function test_creating_an_api_token_focuses_the_new_token_block(): void
    {
        Livewire::actingAs(User::factory()->create(['password' => self::PASSWORD]))
            ->test(ApiTokens::class)
            ->assertDontSeeHtml(self::FOCUS)
            ->set('tokenName', 'Script')
            ->set('abilities', ['documents:read'])
            ->set('lifetime', '30')
            ->set('current_password', self::PASSWORD)
            ->call('create')
            ->assertSeeHtml(self::FOCUS);
    }

    public function test_uploading_and_editing_a_document_focus_their_confirmation(): void
    {
        Storage::fake('documents');
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->set('title', 'Procédure')
            ->call('save')
            ->assertSeeHtml(self::FOCUS);

        $document = Document::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(ShowDocument::class, ['document' => $document->id])
            ->set('title', 'Titre modifie')
            ->call('save')
            ->assertSeeHtml(self::FOCUS);
    }

    public function test_the_reset_link_confirmation_takes_the_focus(): void
    {
        $this->withoutDefer();

        Livewire::test(ForgotPassword::class)
            ->set('email', User::factory()->create()->email)
            ->call('sendLink')
            ->assertSeeHtml(self::FOCUS);
    }

    public function test_a_message_after_a_redirect_is_shown_under_the_title_and_takes_the_focus(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['status' => 'Paiement accepté pour le test.'])
            ->get(route('credits.index'))
            ->assertSeeInOrder(['<h1', self::FOCUS, 'Paiement accepté pour le test.'], false);

        $this->actingAs($user)
            ->withSession(['status' => 'Document supprimé pour le test.'])
            ->get(route('documents.index'))
            ->assertSeeInOrder(['<h1', self::FOCUS, 'Document supprimé pour le test.'], false);
    }
}
