<?php

namespace Tests\Feature\Api;

use App\Enums\ActivityAction;
use App\Enums\ActivityChannel;
use App\Enums\ApiAbility;
use App\Enums\DocumentType;
use App\Events\DocumentUploaded;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\User;
use App\Support\DocumentTypeDetector;
use App\Support\DocumentUploadRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Documents\UsesDocumentFixtures;
use Tests\TestCase;

class DocumentsApiTest extends TestCase
{
    use IssuesApiTokens;
    use RefreshDatabase;
    use UsesDocumentFixtures;

    private const DOCUMENT_FIELDS = ['id', 'title', 'description', 'type', 'original_name', 'size_bytes', 'document_date', 'extraction', 'created_at', 'updated_at'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
    }

    // --- Liste -----------------------------------------------------------------

    public function test_the_list_contains_only_my_documents_most_recent_first(): void
    {
        $user = User::factory()->create();
        $older = Document::factory()->for($user)->create(['created_at' => now()->subDay()]);
        $newer = Document::factory()->for($user)->create();
        Document::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/documents')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissingPath('meta.links');
    }

    public function test_the_list_is_paginated_and_keeps_the_search_in_its_links(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->count(3)->create(['title' => 'Contrat client']);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/documents?search=Contrat&per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('links.next', url('/api/v1/documents?search=Contrat&per_page=2&page=2'));
    }

    public function test_the_search_filters_by_title_and_treats_wildcards_literally(): void
    {
        $user = User::factory()->create();
        $match = Document::factory()->for($user)->create(['title' => 'Remise 10 % fournisseurs']);
        Document::factory()->for($user)->create(['title' => 'Remise 100 clients']);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/documents?search='.urlencode('10 %'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_per_page_above_the_maximum_is_refused(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/documents?per_page=500')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('errors.per_page.0', 'Le champ nombre par page ne doit pas dépasser 100.');
    }

    // --- Détail ----------------------------------------------------------------

    public function test_the_detail_exposes_no_sensitive_field(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create(['title' => 'Mon contrat', 'word_count' => 120]);

        $response = $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/documents/'.$document->id)
            ->assertOk()
            ->assertJsonPath('data.title', 'Mon contrat')
            ->assertJsonPath('data.type', 'txt')
            ->assertJsonPath('data.extraction.status', 'completed')
            ->assertJsonPath('data.extraction.word_count', 120);

        $this->assertSame(self::DOCUMENT_FIELDS, array_keys($response->json('data')));
        $content = $response->getContent() ?: '';
        $this->assertStringNotContainsString($document->file_path, $content);
        $this->assertStringNotContainsString('user_id', $content);
        $this->assertStringNotContainsString('extracted_text', $content);
    }

    /**
     * @return array<string, array{array<string, string|null>, string, string}>
     */
    public static function documentDates(): array
    {
        return [
            'saisie par l\'utilisateur' => [['detected_date' => '2026-03-09', 'user_date' => '2025-12-01'], '2025-12-01', 'user'],
            'trouvée dans le texte' => [['detected_date' => '2026-03-09', 'user_date' => null], '2026-03-09', 'text'],
            'jour du dépôt à défaut' => [['detected_date' => null, 'user_date' => null], '2026-12-24', 'upload'],
        ];
    }

    /**
     * @param  array<string, string|null>  $dates
     */
    #[DataProvider('documentDates')]
    public function test_the_detail_gives_the_date_of_the_document_and_where_it_comes_from(array $dates, string $date, string $source): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create([...$dates, 'created_at' => '2026-12-24 10:00:00']);

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/documents/'.$document->id)
            ->assertOk()
            ->assertJsonPath('data.document_date', ['date' => $date, 'source' => $source]);
    }

    public function test_the_document_of_another_user_answers_404(): void
    {
        $document = Document::factory()->create();
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/documents/'.$document->id)
            ->assertNotFound()
            ->assertJsonPath('code', 'not_found');
    }

    public function test_an_admin_cannot_read_the_document_of_another_user_through_the_api(): void
    {
        $document = Document::factory()->create();
        $admin = User::factory()->admin()->create();

        $this->withToken($this->tokenFor($admin))
            ->getJson('/api/v1/documents/'.$document->id)
            ->assertNotFound();
    }

    public function test_an_identifier_too_long_answers_404_not_500(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->getJson('/api/v1/documents/99999999999999999999')
            ->assertNotFound();
    }

    // --- Dépôt -----------------------------------------------------------------

    /**
     * @return array<string, array{string, string}>
     */
    public static function supportedFiles(): array
    {
        return [
            'texte' => ['procedure.txt', 'txt'],
            'pdf' => ['contrat.pdf', 'pdf'],
            'docx' => ['devis.docx', 'docx'],
        ];
    }

    #[DataProvider('supportedFiles')]
    public function test_a_document_can_be_uploaded_in_each_supported_format(string $fixture, string $type): void
    {
        Event::fake([DocumentUploaded::class]);
        $user = User::factory()->create();

        $response = $this->withToken($this->tokenFor($user, [ApiAbility::DocumentsWrite]))
            ->post('/api/v1/documents', [
                'file' => $this->fixtureUpload($fixture),
                'title' => '  Mon document  ',
                'description' => 'Une description',
            ]);

        $document = Document::query()->sole();
        $response->assertCreated()
            ->assertHeader('Location', url('/api/v1/documents/'.$document->id))
            ->assertJsonPath('data.id', $document->id)
            ->assertJsonPath('data.title', 'Mon document')
            ->assertJsonPath('data.type', $type)
            ->assertJsonPath('data.original_name', $fixture);
        $this->assertSame($user->id, $document->user_id);
        Storage::disk('documents')->assertExists($document->file_path);
        Event::assertDispatched(DocumentUploaded::class, fn (DocumentUploaded $event): bool => $event->document->is($document));
    }

    public function test_the_text_extraction_is_launched_after_the_upload(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->post('/api/v1/documents', ['file' => $this->fixtureUpload('procedure.txt'), 'title' => 'Procédure'])
            ->assertCreated();

        // File d'attente `sync` en test : le job a déjà tourné.
        $this->assertSame('completed', Document::query()->sole()->extraction_status->value);
    }

    public function test_the_upload_is_logged_as_coming_from_the_api(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->post('/api/v1/documents', ['file' => $this->fixtureUpload('procedure.txt'), 'title' => 'Procédure'])
            ->assertCreated();

        $log = ActivityLog::query()->where('action', ActivityAction::DocumentUpload->value)->sole();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame(ActivityChannel::Api, $log->channel);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function refusedFiles(): array
    {
        return [
            'format non autorisé' => ['image.png', 'image.png', 'Ce format n’est pas autorisé : seuls les fichiers TXT, PDF et DOCX sont acceptés.'],
            'faux PDF (texte renommé)' => ['procedure.txt', 'faux.pdf', 'Le contenu de ce fichier ne correspond pas à son extension (c’est un fichier TXT). Renommez-le avec la bonne extension ou choisissez un autre fichier.'],
            'image renommée en PDF' => ['image.png', 'photo.pdf', 'Ce fichier n’est pas accepté : déposez un document TXT, PDF ou DOCX.'],
        ];
    }

    #[DataProvider('refusedFiles')]
    public function test_a_file_whose_real_type_is_not_allowed_is_refused(string $fixture, string $uploadedName, string $message): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->post('/api/v1/documents', ['file' => $this->fixtureUpload($fixture, $uploadedName), 'title' => 'Essai'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'validation_failed')
            ->assertJsonPath('errors.file.0', $message);

        $this->assertSame(0, Document::query()->count());
        $this->assertSame([], Storage::disk('documents')->allFiles());
    }

    public function test_a_file_too_large_is_refused(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->post('/api/v1/documents', ['file' => UploadedFile::fake()->create('gros.txt', 10241), 'title' => 'Gros'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.file.0', 'Le fichier ne doit pas dépasser 10 Mo.');
    }

    public function test_the_file_and_the_title_are_required_with_french_messages(): void
    {
        $user = User::factory()->create();

        $this->withToken($this->tokenFor($user))
            ->postJson('/api/v1/documents', [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Les données envoyées ne sont pas valides.')
            ->assertJsonPath('errors.file.0', 'Le champ fichier est obligatoire.')
            ->assertJsonPath('errors.title.0', 'Le champ titre est obligatoire.');
    }

    public function test_the_hourly_upload_limit_is_shared_with_the_site(): void
    {
        config(['documents.uploads_per_hour' => 1]);
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->post('/api/v1/documents', ['file' => $this->fixtureUpload('procedure.txt'), 'title' => 'Premier'])
            ->assertCreated();

        $this->withToken($token)
            ->post('/api/v1/documents', ['file' => $this->fixtureUpload('procedure.txt'), 'title' => 'Second'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'upload_limit');

        $this->assertSame(1, Document::query()->count());
    }

    /**
     * Deux dépôts parallèles : l'autre requête prend la dernière place pendant que celle-ci
     * vérifie le contenu du fichier. Le dépôt est compté avant d'être enregistré, en une seule
     * opération : il ne peut pas passer au-delà de la limite.
     */
    public function test_a_parallel_upload_cannot_exceed_the_hourly_limit(): void
    {
        config(['documents.uploads_per_hour' => 1]);
        $user = User::factory()->create();
        $key = DocumentUploadRules::limit($user)['key'];

        $this->app->instance(DocumentTypeDetector::class, new class($key) extends DocumentTypeDetector
        {
            private int $calls = 0;

            public function __construct(private string $limitKey) {}

            public function detect(string $path): ?DocumentType
            {
                if (++$this->calls === 2) {
                    RateLimiter::hit($this->limitKey, 3600);
                }

                return parent::detect($path);
            }
        });

        $this->withToken($this->tokenFor($user))
            ->post('/api/v1/documents', ['file' => $this->fixtureUpload('procedure.txt'), 'title' => 'Course'])
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'upload_limit');

        $this->assertSame(0, Document::query()->count());
    }

    public function test_an_upload_over_the_limit_is_refused_before_its_file_is_inspected(): void
    {
        config(['documents.uploads_per_hour' => 1]);
        $user = User::factory()->create();
        RateLimiter::hit(DocumentUploadRules::limit($user)['key'], 3600);
        $this->mock(DocumentTypeDetector::class)->shouldNotReceive('detect');

        $this->withToken($this->tokenFor($user))
            ->post('/api/v1/documents', ['file' => $this->fixtureUpload('procedure.txt'), 'title' => 'Refusé'])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('code', 'upload_limit');
    }

    public function test_a_refused_file_does_not_use_up_the_hourly_limit(): void
    {
        config(['documents.uploads_per_hour' => 1]);
        $user = User::factory()->create();
        $token = $this->tokenFor($user);

        $this->withToken($token)
            ->post('/api/v1/documents', ['file' => UploadedFile::fake()->createWithContent('faux.pdf', 'Du texte.'), 'title' => 'Faux'])
            ->assertUnprocessable();

        $this->withToken($token)
            ->post('/api/v1/documents', ['file' => $this->fixtureUpload('procedure.txt'), 'title' => 'Vrai'])
            ->assertCreated();
    }

    // --- Suppression -------------------------------------------------------------

    public function test_a_document_and_its_file_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user);

        $this->withToken($this->tokenFor($user, [ApiAbility::DocumentsWrite]))
            ->deleteJson('/api/v1/documents/'.$document->id)
            ->assertNoContent();

        $this->assertModelMissing($document);
        Storage::disk('documents')->assertMissing($document->file_path);
    }

    public function test_the_deletion_is_logged_as_coming_from_the_api(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user);

        $this->withToken($this->tokenFor($user))
            ->deleteJson('/api/v1/documents/'.$document->id)
            ->assertNoContent();

        $log = ActivityLog::query()->sole();
        $this->assertSame(ActivityAction::DocumentDelete, $log->action);
        $this->assertSame(ActivityChannel::Api, $log->channel);
    }

    public function test_the_document_of_another_user_cannot_be_deleted(): void
    {
        $document = $this->storedDocumentFor(User::factory()->create());

        $this->withToken($this->tokenFor(User::factory()->admin()->create()))
            ->deleteJson('/api/v1/documents/'.$document->id)
            ->assertNotFound();

        $this->assertModelExists($document);
        Storage::disk('documents')->assertExists($document->file_path);
    }

    private function storedDocumentFor(User $user): Document
    {
        $document = Document::factory()->for($user)->create(['file_path' => 'a1b2c3.txt']);
        Storage::disk('documents')->put($document->file_path, 'contenu');

        return $document;
    }
}
