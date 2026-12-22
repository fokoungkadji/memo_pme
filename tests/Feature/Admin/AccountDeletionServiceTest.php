<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Exceptions\LastAdminException;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountDeletionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_deletes_an_account_its_documents_and_their_files(): void
    {
        $disk = Storage::fake('documents');
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();
        $disk->put('sien.pdf', 'contenu');
        $disk->put('autre.pdf', 'contenu');
        Document::factory()->for($account)->create(['file_path' => 'sien.pdf']);
        $otherDocument = Document::factory()->create(['file_path' => 'autre.pdf']);

        app(AccountDeletionService::class)->delete($account, $admin);

        $this->assertDatabaseMissing('users', ['id' => $account->id]);
        $this->assertDatabaseMissing('documents', ['user_id' => $account->id]);
        $disk->assertMissing('sien.pdf');
        $disk->assertExists('autre.pdf');
        $this->assertDatabaseHas('documents', ['id' => $otherDocument->id]);
    }

    public function test_the_activity_log_of_the_deleted_account_is_kept_without_owner(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();
        $previousLog = ActivityLog::factory()->for($account)->create(['action' => ActivityAction::Login]);

        app(AccountDeletionService::class)->delete($account, $admin);

        $this->assertDatabaseHas('activity_logs', ['id' => $previousLog->id, 'user_id' => null, 'action' => 'login']);
    }

    public function test_an_admin_deletion_is_logged_with_the_admin_as_author_and_the_account_as_target(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();

        app(AccountDeletionService::class)->delete($account, $admin);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => ActivityAction::AdminUserDeleted->value,
            'subject_type' => 'user',
            'subject_id' => $account->id,
        ]);
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AccountDeleted)->count());
    }

    public function test_a_self_deletion_is_logged_as_account_deleted(): void
    {
        $account = User::factory()->create();

        app(AccountDeletionService::class)->delete($account);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => null,
            'action' => ActivityAction::AccountDeleted->value,
            'subject_type' => null,
        ]);
    }

    public function test_the_sessions_and_api_tokens_of_the_deleted_account_are_removed(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();
        DB::table('sessions')->insert([
            'id' => 'session-du-compte',
            'user_id' => $account->id,
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
        $account->createToken('api');

        app(AccountDeletionService::class)->delete($account, $admin);

        $this->assertDatabaseMissing('sessions', ['id' => 'session-du-compte']);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $account->id]);
    }

    public function test_the_last_active_admin_is_not_deleted_and_no_log_line_is_left(): void
    {
        $admin = User::factory()->admin()->create();

        try {
            app(AccountDeletionService::class)->delete($admin);
            $this->fail('La suppression du dernier administrateur aurait dû être refusée.');
        } catch (LastAdminException) {
            $this->assertDatabaseHas('users', ['id' => $admin->id]);
            $this->assertSame(0, ActivityLog::count());
        }
    }
}
