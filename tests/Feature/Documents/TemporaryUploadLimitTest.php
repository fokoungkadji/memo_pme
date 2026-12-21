<?php

namespace Tests\Feature\Documents;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\FileUploadController;
use Tests\TestCase;

/**
 * L'envoi temporaire de Livewire écrit le fichier sur le disque avant tout contrôle
 * du contenu : il a sa propre limite, plus stricte que celle des pages.
 */
class TemporaryUploadLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Crée le faux disque temporaire de Livewire (il ne le fait qu'au premier usage par un composant).
        FileUploadConfiguration::storage();
    }

    public function test_the_livewire_upload_route_uses_the_named_document_upload_limiter(): void
    {
        $middleware = array_map(fn ($middleware): string => $middleware->middleware, FileUploadController::middleware());

        $this->assertContains('throttle:document-uploads', $middleware);
        $this->assertContains('auth', $middleware);
        $this->assertNotContains('throttle:60,1', $middleware);
    }

    public function test_a_guest_cannot_send_a_temporary_upload(): void
    {
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), absolute: false);
        $filesBefore = count(FileUploadConfiguration::storage()->allFiles('livewire-tmp'));

        $this->postJson($url, ['files' => [UploadedFile::fake()->createWithContent('note.txt', 'Bonjour')]])
            ->assertUnauthorized();

        $this->assertCount($filesBefore, FileUploadConfiguration::storage()->allFiles('livewire-tmp'));
    }

    public function test_temporary_uploads_are_limited_per_user(): void
    {
        config(['documents.temporary_uploads_per_minute' => 2]);
        $user = User::factory()->create();
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), absolute: false);

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $this->actingAs($user)
                ->post($url, ['files' => [UploadedFile::fake()->createWithContent('note.txt', 'Bonjour')]])
                ->assertOk();
        }

        $this->actingAs($user)
            ->post($url, ['files' => [UploadedFile::fake()->createWithContent('note.txt', 'Bonjour')]])
            ->assertTooManyRequests();
    }

    public function test_the_limit_of_one_user_does_not_block_another(): void
    {
        config(['documents.temporary_uploads_per_minute' => 1]);
        $url = URL::temporarySignedRoute('livewire.upload-file', now()->addMinutes(5), absolute: false);

        $this->actingAs(User::factory()->create())
            ->post($url, ['files' => [UploadedFile::fake()->createWithContent('note.txt', 'Bonjour')]])
            ->assertOk();

        $this->actingAs(User::factory()->create())
            ->post($url, ['files' => [UploadedFile::fake()->createWithContent('note.txt', 'Bonjour')]])
            ->assertOk();
    }
}
