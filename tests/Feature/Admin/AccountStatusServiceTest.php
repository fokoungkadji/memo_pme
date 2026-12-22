<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Exceptions\LastAdminException;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\AccountStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountStatusServiceTest extends TestCase
{
    use RefreshDatabase;

    private function storeSession(User $user, string $id): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '203.0.113.7',
            'user_agent' => 'Test',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    public function test_deactivating_an_account_marks_it_inactive_and_logs_it_with_its_target(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();

        $changed = app(AccountStatusService::class)->deactivate($account, $admin);

        $this->assertTrue($changed);
        $this->assertFalse($account->fresh()?->is_active);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => ActivityAction::AdminUserDeactivated->value,
            'subject_type' => 'user',
            'subject_id' => $account->id,
        ]);
    }

    public function test_deactivating_an_account_ends_all_its_sessions(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create(['remember_token' => 'ancien-jeton']);
        $other = User::factory()->create();
        $this->storeSession($account, 'session-ordinateur');
        $this->storeSession($account, 'session-telephone');
        $this->storeSession($other, 'session-autre-compte');
        $account->createToken('api');

        app(AccountStatusService::class)->deactivate($account, $admin);

        $this->assertDatabaseMissing('sessions', ['user_id' => $account->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'session-autre-compte']);
        $this->assertSame(0, $account->tokens()->count());
        $this->assertNotSame('ancien-jeton', $account->fresh()?->getRememberToken());
    }

    public function test_deactivating_an_inactive_account_changes_nothing(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->inactive()->create();

        $changed = app(AccountStatusService::class)->deactivate($account, $admin);

        $this->assertFalse($changed);
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminUserDeactivated)->count());
    }

    public function test_the_last_active_admin_cannot_be_deactivated(): void
    {
        $admin = User::factory()->admin()->create();

        try {
            app(AccountStatusService::class)->deactivate($admin, $admin);
            $this->fail('La désactivation du dernier administrateur aurait dû être refusée.');
        } catch (LastAdminException) {
            $this->assertTrue($admin->fresh()?->is_active);
            $this->assertSame(0, ActivityLog::count());
        }
    }

    public function test_reactivating_an_account_marks_it_active_and_logs_it(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->inactive()->create();

        $changed = app(AccountStatusService::class)->reactivate($account, $admin);

        $this->assertTrue($changed);
        $this->assertTrue($account->fresh()?->is_active);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => ActivityAction::AdminUserReactivated->value,
            'subject_type' => 'user',
            'subject_id' => $account->id,
        ]);
    }

    public function test_reactivating_an_active_account_changes_nothing(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();

        $this->assertFalse(app(AccountStatusService::class)->reactivate($account, $admin));
        $this->assertSame(0, ActivityLog::count());
    }
}
