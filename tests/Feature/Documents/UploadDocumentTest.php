<?php

namespace Tests\Feature\Documents;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Enums\DocumentType;
use App\Events\DocumentUploaded;
use App\Livewire\Documents\UploadDocument;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\User;
use App\Support\DocumentTypeDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UploadDocumentTest extends TestCase
{
    use RefreshDatabase;
    use UsesDocumentFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
    }

    /**
     * @return array<string, array{string, DocumentType}>
     */
    public static function supportedFiles(): array
    {
        return [
            'texte' => ['procedure.txt', DocumentType::Txt],
            'pdf' => ['contrat.pdf', DocumentType::Pdf],
            'docx' => ['devis.docx', DocumentType::Docx],
        ];
    }

    #[DataProvider('supportedFiles')]
    public function test_a_user_can_upload_each_supported_format(string $fixture, DocumentType $type): void
    {
        Event::fake([DocumentUploaded::class]);
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload($fixture))
            ->set('title', 'Mon document')
            ->set('description', 'Une description')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('document-uploaded');

        $document = Document::query()->sole();
        $this->assertTrue($document->user->is($user));
        $this->assertSame('Mon document', $document->title);
        $this->assertSame('Une description', $document->description);
        $this->assertSame($fixture, $document->original_name);
        $this->assertSame($type, $document->type);
        $this->assertNotNull($document->created_at);
        Storage::disk('documents')->assertExists($document->file_path);
        $this->assertSame(filesize(base_path('tests/Fixtures/documents/'.$fixture)), $document->size_bytes);
        Event::assertDispatched(DocumentUploaded::class, fn (DocumentUploaded $event): bool => $event->document->is($document));
    }

    public function test_the_stored_file_name_is_generated_by_the_server(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('contrat.pdf', '../../etc/mon contrat.pdf'))
            ->call('save')
            ->assertHasNoErrors();

        $document = Document::query()->sole();
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.pdf$/', $document->file_path);
        $this->assertSame('mon contrat.pdf', $document->original_name);
    }

    /**
     * Livewire garde l'envoi temporaire 24 heures : une copie du document survivrait
     * à sa suppression si elle n'était pas effacée dès le dépôt.
     */
    public function test_the_temporary_upload_is_deleted_once_the_document_is_stored(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('contrat.pdf'));
        $temporaryPath = $component->get('file')->getRealPath();
        $this->assertFileExists($temporaryPath);

        $component->call('save')->assertHasNoErrors();

        $this->assertFileDoesNotExist($temporaryPath);
    }

    public function test_the_temporary_upload_of_a_refused_file_is_deleted(): void
    {
        $temporaryDisk = FileUploadConfiguration::storage();
        $component = Livewire::actingAs(User::factory()->create())->test(UploadDocument::class);
        $filesBefore = count($temporaryDisk->allFiles('livewire-tmp'));

        $component->set('file', $this->fixtureUpload('image.png'))
            ->assertHasErrors('file')
            ->assertSet('file', null);

        $this->assertCount($filesBefore, $temporaryDisk->allFiles('livewire-tmp'));
    }

    public function test_the_previous_temporary_upload_is_deleted_when_another_file_is_chosen(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('contrat.pdf'));
        $firstPath = $component->get('file')->getRealPath();

        $component->set('file', $this->fixtureUpload('devis.docx'));

        $this->assertFileDoesNotExist($firstPath);
    }

    public function test_the_previous_temporary_upload_is_deleted_when_a_new_upload_fails(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('contrat.pdf'));
        $firstPath = $component->get('file')->getRealPath();

        $component->call('_uploadErrored', 'file', null, false);

        $this->assertFileDoesNotExist($firstPath);
    }

    public function test_the_title_is_prefilled_with_the_file_name(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('devis.docx', 'Devis client 2026.docx'))
            ->assertSet('title', 'Devis client 2026');
    }

    public function test_a_title_typed_by_the_user_is_kept_when_the_file_changes(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('title', 'Mon titre')
            ->set('file', $this->fixtureUpload('devis.docx'))
            ->assertSet('title', 'Mon titre');
    }

    public function test_the_description_is_optional(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull(Document::query()->sole()->description);
    }

    public function test_the_upload_is_logged_without_the_content(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->call('save');

        $log = ActivityLog::query()->sole();
        $this->assertSame(ActivityAction::DocumentUpload, $log->action);
        $this->assertSame($user->id, $log->user_id);
        $this->assertStringNotContainsString('badge', json_encode($log->toArray(), JSON_THROW_ON_ERROR));
    }

    public function test_the_form_is_reset_after_an_upload(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->set('description', 'Note')
            ->call('save')
            ->assertSet('file', null)
            ->assertSet('title', '')
            ->assertSet('description', '')
            ->assertSee('Votre document a été ajouté.');
    }

    public function test_a_file_with_a_forbidden_extension_gets_the_allowed_formats_message(): void
    {
        foreach (['programme.exe', 'image.png', 'archive.zip', 'script.php', 'sans-extension'] as $name) {
            Livewire::actingAs(User::factory()->create())
                ->test(UploadDocument::class)
                ->set('file', UploadedFile::fake()->createWithContent($name, 'Du texte ordinaire'))
                ->assertHasErrors('file')
                ->assertSee('Ce format n’est pas autorisé : seuls les fichiers TXT, PDF et DOCX sont acceptés');
        }
    }

    public function test_an_empty_file_is_refused_with_a_dedicated_message(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', UploadedFile::fake()->createWithContent('vide.txt', ''))
            ->assertHasErrors(['file' => 'Ce fichier est vide.']);
    }

    public function test_the_forbidden_format_message_does_not_describe_the_content(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', UploadedFile::fake()->createWithContent('programme.exe', 'Du texte ordinaire'))
            ->assertDontSee('ne correspond pas à son extension');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function refusedFiles(): array
    {
        return [
            'format interdit' => ['archive.zip', 'Du texte ordinaire', 'Ce format n’est pas autorisé : seuls les fichiers TXT, PDF et DOCX sont acceptés.'],
            'fichier vide' => ['vide.txt', '', 'Ce fichier est vide.'],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_submitting_after_a_refused_file_keeps_the_refusal_message(string $name, string $contents, string $message): void
    {
        Event::fake([DocumentUploaded::class]);

        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', UploadedFile::fake()->createWithContent($name, $contents))
            ->assertHasErrors('file')
            ->set('title', 'Mon document')
            ->call('save');

        $this->assertSame([$message], $component->errors()->get('file'));
        $component->assertHasNoErrors('title');
        Event::assertNotDispatched(DocumentUploaded::class);
    }

    #[DataProvider('refusedFiles')]
    public function test_a_refused_file_asks_the_picker_to_forget_its_name(string $name, string $contents, string $message): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', UploadedFile::fake()->createWithContent($name, $contents))
            ->assertDispatched('file-input-reset', model: 'file');

        $this->assertSame([$message], $component->errors()->get('file'));
    }

    public function test_a_file_whose_content_is_refused_on_save_asks_the_picker_to_forget_its_name(): void
    {
        // Contenu reconnu à la validation (choix puis envoi), illisible au moment du dépôt.
        $this->mock(DocumentTypeDetector::class)
            ->shouldReceive('detect')
            ->andReturn(DocumentType::Txt, DocumentType::Txt, null);

        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', UploadedFile::fake()->createWithContent('note.txt', 'Du texte ordinaire'))
            ->set('title', 'Faux PDF')
            ->call('save')
            ->assertHasErrors('file')
            ->assertDispatched('file-input-reset', model: 'file');
    }

    public function test_submitting_after_a_failed_temporary_upload_keeps_the_upload_message(): void
    {
        $errors = json_encode(['errors' => ['files.0' => ['trop gros']]], JSON_THROW_ON_ERROR);

        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->call('_uploadErrored', 'file', $errors, false)
            ->set('title', 'Mon document')
            ->call('save');

        $this->assertSame(['Le fichier n’a pas pu être envoyé. Vérifiez qu’il ne dépasse pas 10 Mo, puis réessayez dans une minute.'], $component->errors()->get('file'));
    }

    public function test_without_any_previous_file_the_file_is_simply_required(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('title', 'Mon document')
            ->call('save');

        $this->assertSame(['Le champ fichier est obligatoire.'], $component->errors()->get('file'));
    }

    public function test_after_a_refusal_a_valid_file_is_accepted_and_the_refusal_is_forgotten(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', UploadedFile::fake()->createWithContent('archive.zip', 'Du texte'))
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->call('save')
            ->assertHasNoErrors()
            ->set('title', 'Sans fichier')
            ->call('save');

        $this->assertSame(['Le champ fichier est obligatoire.'], $component->errors()->get('file'));
    }

    public function test_the_error_of_a_previous_attempt_disappears_when_a_new_file_is_chosen(): void
    {
        $component = Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', UploadedFile::fake()->createWithContent('programme.exe', 'Du texte'))
            ->assertHasErrors('file');

        $component->set('file', $this->fixtureUpload('procedure.txt'))
            ->assertHasNoErrors();
    }

    public function test_the_stale_title_error_disappears_when_a_new_file_is_chosen(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->set('title', '')
            ->call('save')
            ->assertHasErrors(['title' => 'required'])
            ->set('file', $this->fixtureUpload('contrat.pdf'))
            ->assertHasNoErrors()
            ->assertSet('title', 'contrat');
    }

    public function test_a_new_invalid_file_replaces_the_previous_error(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt', 'faux.pdf'))
            ->assertHasErrors('file')
            ->set('file', UploadedFile::fake()->createWithContent('programme.exe', 'Du texte'))
            ->assertHasErrors('file')
            ->assertDontSee('ne correspond pas à son extension');
    }

    public function test_a_file_of_another_type_is_refused(): void
    {
        $this->assertRefused($this->fixtureUpload('image.png'));
    }

    public function test_a_text_file_renamed_as_pdf_is_refused(): void
    {
        $this->assertRefused($this->fixtureUpload('procedure.txt', 'faux.pdf'));
    }

    public function test_a_zip_archive_renamed_as_docx_is_refused(): void
    {
        $this->assertRefused($this->fixtureUpload('archive.zip', 'faux.docx'));
    }

    public function test_a_pdf_with_a_txt_extension_is_refused(): void
    {
        $this->assertRefused($this->fixtureUpload('contrat.pdf', 'contrat.txt'));
    }

    public function test_a_file_over_the_configured_size_is_refused(): void
    {
        config(['documents.max_size_kb' => 1]);

        $this->assertRefused(UploadedFile::fake()->createWithContent('gros.txt', str_repeat('a', 2048)));
    }

    /**
     * Fichier refusé dès l'envoi temporaire de Livewire (trop gros pour la règle d'envoi,
     * pour PHP, ou limite d'envois atteinte) : le serveur ne sait pas laquelle, le message
     * couvre donc les deux causes, sans nom de champ technique.
     */
    public function test_a_failed_temporary_upload_shows_a_clear_message(): void
    {
        $errors = json_encode(['errors' => ['files.0' => ['Le fichier files.0 ne doit pas peser plus de 10240 kilo-octets.']]], JSON_THROW_ON_ERROR);

        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->call('_uploadErrored', 'file', $errors, false)
            ->assertHasErrors('file')
            ->assertSee('Le fichier n’a pas pu être envoyé. Vérifiez qu’il ne dépasse pas 10 Mo, puis réessayez dans une minute.')
            ->assertDontSee('kilo-octets');
    }

    public function test_an_upload_rejected_by_php_or_the_rate_limit_shows_the_same_clear_message(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->call('_uploadErrored', 'file', null, false)
            ->assertSee('Le fichier n’a pas pu être envoyé. Vérifiez qu’il ne dépasse pas 10 Mo, puis réessayez dans une minute.');
    }

    public function test_a_failed_upload_hides_the_previous_success_message(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->call('save')
            ->assertSet('saved', true)
            ->call('_uploadErrored', 'file', null, false)
            ->assertSet('saved', false);
    }

    public function test_a_file_is_required(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('title', 'Sans fichier')
            ->call('save')
            ->assertHasErrors(['file' => 'required']);

        $this->assertSame(0, Document::query()->count());
    }

    public function test_the_title_is_required_and_limited(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->set('title', str_repeat('a', 256))
            ->call('save')
            ->assertHasErrors(['title' => 'max']);

        $this->assertSame(0, Document::query()->count());
    }

    public function test_an_unverified_user_cannot_upload(): void
    {
        Livewire::actingAs(User::factory()->unverified()->create())
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->call('save')
            ->assertForbidden();

        $this->assertSame(0, Document::query()->count());
    }

    public function test_uploads_are_rate_limited_per_user(): void
    {
        config(['documents.uploads_per_hour' => 1]);
        $component = Livewire::actingAs(User::factory()->create())->test(UploadDocument::class);

        $component->set('file', $this->fixtureUpload('procedure.txt'))->call('save')->assertHasNoErrors();
        $component->set('file', $this->fixtureUpload('procedure.txt'))->call('save')->assertHasErrors('file');

        $this->assertSame(1, Document::query()->count());
    }

    private function assertRefused(UploadedFile $file): void
    {
        Event::fake([DocumentUploaded::class]);

        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->set('file', $file)
            ->set('title', 'Refusé')
            ->call('save')
            ->assertHasErrors('file');

        $this->assertSame(0, Document::query()->count());
        $this->assertSame([], Storage::disk('documents')->allFiles());
        Event::assertNotDispatched(DocumentUploaded::class);
    }

    public function test_the_upload_log_targets_the_new_document_with_its_title(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(UploadDocument::class)
            ->set('file', $this->fixtureUpload('procedure.txt'))
            ->set('title', 'Procédure d’accueil')
            ->call('save');

        $log = ActivityLog::query()->sole();
        $this->assertSame(ActivitySubject::Document, $log->subject_type);
        $this->assertSame(Document::query()->sole()->id, $log->subject_id);
        $this->assertSame('Procédure d’accueil', $log->subject_label);
    }
}
