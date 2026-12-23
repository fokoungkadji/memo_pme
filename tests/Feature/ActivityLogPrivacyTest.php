<?php

namespace Tests\Feature;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\ActivityLogger;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vie privée du journal d'activité (docs/security.md, § 10) :
 * - à la suppression d'un compte, le titre de ses documents (`subject_label`) est remplacé par
 *   un texte neutre dans ses lignes et dans celles des administrateurs qui les ont consultés ;
 * - les lignes de plus de 12 mois sont supprimées par une commande planifiée chaque jour.
 */
class ActivityLogPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_your_own_account_replaces_your_document_titles_in_the_journal(): void
    {
        [$account, $admin, $document] = $this->accountWithJournal('Bilan médical de Claire');
        $otherLog = $this->otherUsersDocumentLog();

        app(AccountDeletionService::class)->delete($account);

        $this->assertJournalHasNoTitle('Bilan médical de Claire');
        $this->assertSame(2, ActivityLog::query()->where('subject_label', ActivityLog::ANONYMIZED_DOCUMENT_LABEL)->count());
        $this->assertSame('Contrat fournisseur', $otherLog->fresh()?->subject_label);
        $this->assertSame($document->id, ActivityLog::query()->where('action', ActivityAction::AdminDocumentViewed)->value('subject_id'));
        $this->assertTrue($admin->exists);
    }

    public function test_an_admin_deleting_an_account_also_replaces_its_document_titles(): void
    {
        [$account, $admin] = $this->accountWithJournal('Arrêt maladie 2026');
        $otherLog = $this->otherUsersDocumentLog();

        app(AccountDeletionService::class)->delete($account, $admin);

        $this->assertJournalHasNoTitle('Arrêt maladie 2026');
        $this->assertSame('Contrat fournisseur', $otherLog->fresh()?->subject_label);
        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::AdminUserDeleted)->count());
    }

    public function test_a_document_deleted_before_the_account_loses_its_title_too(): void
    {
        [$account, $admin, $document] = $this->accountWithJournal('Bilan médical de Claire');
        app(ActivityLogger::class)->record(ActivityAction::DocumentDelete, $account, $document);
        $document->delete();

        app(AccountDeletionService::class)->delete($account);

        $this->assertJournalHasNoTitle('Bilan médical de Claire');
        $this->assertSame(3, ActivityLog::query()->where('subject_label', ActivityLog::ANONYMIZED_DOCUMENT_LABEL)->count());
    }

    public function test_deleting_an_admin_keeps_the_titles_of_documents_it_looked_at(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();
        $otherLog = $this->otherUsersDocumentLog();
        $viewed = app(ActivityLogger::class)->record(ActivityAction::AdminDocumentViewed, $admin, Document::query()->findOrFail($otherLog->subject_id));

        app(AccountDeletionService::class)->delete($admin);

        $this->assertSame('Contrat fournisseur', $viewed?->fresh()?->subject_label);
        $this->assertSame('Contrat fournisseur', $otherLog->fresh()?->subject_label);
    }

    public function test_the_journal_names_an_anonymized_document_without_quotes(): void
    {
        [$account, $admin] = $this->accountWithJournal('Bilan médical de Claire');
        app(AccountDeletionService::class)->delete($account, $admin);

        $this->actingAs($admin)
            ->get(route('admin.activity.index'))
            ->assertOk()
            ->assertSee('Document supprimé')
            ->assertDontSee('Bilan médical de Claire')
            ->assertDontSee("«\u{00A0}Document supprimé\u{00A0}»", false);
    }

    public function test_journal_lines_older_than_twelve_months_are_pruned(): void
    {
        $old = ActivityLog::factory()->create(['created_at' => now()->subMonths(12)->subDay()]);
        $recent = ActivityLog::factory()->create(['created_at' => now()->subMonths(12)->addDay()]);

        $this->artisan('model:prune', ['--model' => [ActivityLog::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
    }

    public function test_the_journal_pruning_is_scheduled_every_day(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'model:prune') && str_contains((string) $event->command, 'ActivityLog'));

        $this->assertNotNull($event, 'La purge du journal n’est pas planifiée.');
        $this->assertSame('0 3 * * *', $event->expression);
    }

    /**
     * Un compte avec un document, sa ligne de dépôt et la consultation du document par un admin.
     *
     * @return array{User, User, Document}
     */
    private function accountWithJournal(string $title): array
    {
        $account = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->for($account)->create(['title' => $title]);
        $logger = app(ActivityLogger::class);

        $logger->record(ActivityAction::DocumentUpload, $account, $document);
        $logger->record(ActivityAction::AdminDocumentViewed, $admin, $document);

        return [$account, $admin, $document];
    }

    private function otherUsersDocumentLog(): ActivityLog
    {
        $other = User::factory()->create();
        $document = Document::factory()->for($other)->create(['title' => 'Contrat fournisseur']);

        $log = app(ActivityLogger::class)->record(ActivityAction::DocumentUpload, $other, $document);
        $this->assertNotNull($log);

        return $log;
    }

    private function assertJournalHasNoTitle(string $title): void
    {
        $this->assertSame(0, ActivityLog::query()->where('subject_label', $title)->count(), "Le titre « {$title} » est resté dans le journal.");
    }
}
