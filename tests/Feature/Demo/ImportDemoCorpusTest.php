<?php

namespace Tests\Feature\Demo;

use App\Jobs\ExtractDocumentText;
use App\Models\Document;
use App\Models\User;
use App\Support\DocumentUploadRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImportDemoCorpusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('documents.disk'));
        Queue::fake();
    }

    public function test_the_first_run_stops_at_the_hourly_upload_limit(): void
    {
        $account = User::factory()->create();

        $this->artisan('demo:import-corpus', ['user' => $account->id, '--force' => true])
            ->expectsOutputToContain('Limite de dépôts atteinte')
            ->assertSuccessful();

        $this->assertSame(20, $account->documents()->count());
        Queue::assertPushed(ExtractDocumentText::class, 20);
        $this->assertTrue(RateLimiter::tooManyAttempts(DocumentUploadRules::limit($account)['key'], 20));
    }

    public function test_three_runs_an_hour_apart_import_the_whole_corpus_without_duplicates(): void
    {
        $account = User::factory()->create();

        foreach (range(1, 3) as $run) {
            $this->artisan('demo:import-corpus', ['user' => $account->id, '--force' => true])->assertSuccessful();
            $this->travel(61)->minutes();
        }

        $this->artisan('demo:import-corpus', ['user' => $account->id, '--force' => true])->assertSuccessful();

        $this->assertSame(42, $account->documents()->count());
        $this->assertSame(42, $account->documents()->distinct()->count('original_name'));
        $this->assertCount(42, Storage::disk((string) config('documents.disk'))->allFiles());
    }

    public function test_the_titles_are_those_used_by_the_evaluation_bench(): void
    {
        $account = User::factory()->create();

        $this->artisan('demo:import-corpus', ['user' => $account->id, '--force' => true])->assertSuccessful();

        // Titre de la source Markdown, puis première ligne du texte pour un fichier sans source.
        $this->assertSame(
            $this->sourceTitle('01-procedure-remboursement-frais'),
            $this->titleOf($account, '01-procedure-remboursement-frais.docx'),
        );
        $firstLine = strtok((string) file_get_contents(base_path('demo/corpus/documents/12-note-fermeture-annuelle-2026.txt')), "\n");
        $this->assertSame(trim((string) $firstLine), $this->titleOf($account, '12-note-fermeture-annuelle-2026.txt'));
    }

    public function test_it_shows_the_account_and_asks_before_writing(): void
    {
        $account = User::factory()->create();

        $this->artisan('demo:import-corpus', ['user' => $account->id])
            ->expectsOutputToContain($account->email)
            ->expectsConfirmation('Déposer le corpus dans ce compte ?', 'no')
            ->assertFailed();

        $this->assertSame(0, Document::query()->count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $account = User::factory()->create();

        $this->artisan('demo:import-corpus', ['user' => $account->id, '--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Document::query()->count());
        $this->assertSame(0, RateLimiter::attempts(DocumentUploadRules::limit($account)['key']));
    }

    public function test_the_upload_rules_of_the_site_are_applied(): void
    {
        config(['documents.max_size_kb' => 1]);
        $account = User::factory()->create();

        $this->artisan('demo:import-corpus', ['user' => $account->id, '--force' => true])->assertFailed();

        $this->assertSame(0, $account->documents()->where('size_bytes', '>', 1024)->count());
    }

    public function test_it_refuses_an_unknown_administrator_inactive_or_unverified_account(): void
    {
        $refused = [
            999999,
            User::factory()->admin()->create()->id,
            User::factory()->inactive()->create()->id,
            User::factory()->unverified()->create()->id,
            'abc',
        ];

        foreach ($refused as $identifier) {
            $this->artisan('demo:import-corpus', ['user' => $identifier, '--force' => true])->assertFailed();
        }

        $this->assertSame(0, Document::query()->count());
    }

    private function titleOf(User $account, string $originalName): string
    {
        return (string) $account->documents()->where('original_name', $originalName)->value('title');
    }

    private function sourceTitle(string $name): string
    {
        preg_match('/^title:\s*(.+)$/m', (string) file_get_contents(base_path("demo/corpus/sources/{$name}.md")), $found);

        return trim($found[1]);
    }
}
