<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DownloadDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
    }

    public function test_the_owner_downloads_the_original_file_under_its_original_name(): void
    {
        $user = User::factory()->create();
        $document = $this->storedDocumentFor($user, 'contenu du contrat');

        $response = $this->actingAs($user)->get(route('documents.download', $document));

        $response->assertOk()->assertDownload('contrat-2026.pdf');
        $this->assertSame('contenu du contrat', $response->streamedContent());
    }

    public function test_another_user_gets_a_not_found_page_when_downloading_the_document(): void
    {
        $document = $this->storedDocumentFor(User::factory()->create(), 'secret');

        $response = $this->actingAs(User::factory()->create())->get(route('documents.download', $document));

        $response->assertNotFound()->assertDontSee('secret');
    }

    public function test_an_admin_gets_a_not_found_page_when_downloading_the_document_of_another_user(): void
    {
        $document = $this->storedDocumentFor(User::factory()->create(), 'secret');

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('documents.download', $document))
            ->assertNotFound();
    }

    public function test_an_unknown_document_gives_a_not_found_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/documents/999999/telecharger')
            ->assertNotFound();
    }

    public function test_an_identifier_too_large_for_an_integer_gives_a_not_found_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/documents/99999999999999999999999/telecharger')
            ->assertNotFound();
    }

    public function test_guests_cannot_download_a_document(): void
    {
        $document = $this->storedDocumentFor(User::factory()->create(), 'secret');

        $this->get(route('documents.download', $document))->assertRedirect(route('login'));
    }

    public function test_an_inactive_owner_cannot_download(): void
    {
        $user = User::factory()->inactive()->create();
        $document = $this->storedDocumentFor($user, 'contenu');

        $this->actingAs($user)
            ->get(route('documents.download', $document))
            ->assertRedirect(route('login'));
    }

    public function test_a_missing_file_gives_a_not_found_page(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();

        $this->actingAs($user)
            ->get(route('documents.download', $document))
            ->assertNotFound();
    }

    public function test_the_private_disk_is_not_served_over_http(): void
    {
        $this->assertFalse((bool) config('filesystems.disks.documents.serve', false));
        $this->assertStringStartsWith(storage_path('app/private'), (string) config('filesystems.disks.documents.root'));
    }

    private function storedDocumentFor(User $user, string $contents): Document
    {
        $document = Document::factory()->for($user)->create([
            'original_name' => 'contrat-2026.pdf',
            'file_path' => 'b7c1e2a4-0000-4000-8000-000000000001.pdf',
        ]);
        Storage::disk('documents')->put($document->file_path, $contents);

        return $document;
    }
}
