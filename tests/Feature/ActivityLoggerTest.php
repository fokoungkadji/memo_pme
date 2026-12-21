<?php

namespace Tests\Feature;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class ActivityLoggerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_the_action_the_user_and_the_request_ip(): void
    {
        $user = User::factory()->create();
        $this->app['request']->server->set('REMOTE_ADDR', '203.0.113.7');

        $log = app(ActivityLogger::class)->record(ActivityAction::DocumentUpload, $user);

        $this->assertNotNull($log);
        $this->assertDatabaseHas('activity_logs', [
            'id' => $log->id,
            'user_id' => $user->id,
            'action' => 'document.upload',
            'ip_address' => '203.0.113.7',
        ]);
        $this->assertNotNull($log->created_at);
    }

    public function test_it_records_an_action_without_user(): void
    {
        $log = app(ActivityLogger::class)->record(ActivityAction::LoginFailed);

        $this->assertNull($log?->user_id);
        $this->assertSame(ActivityAction::LoginFailed, $log?->action);
    }

    public function test_every_planned_action_can_be_recorded(): void
    {
        foreach (ActivityAction::cases() as $action) {
            app(ActivityLogger::class)->record($action);
        }

        $this->assertSame(count(ActivityAction::cases()), ActivityLog::count());
    }

    public function test_a_failure_of_the_journal_does_not_break_the_caller(): void
    {
        ActivityLog::saving(function (): never {
            throw new RuntimeException('Écriture impossible');
        });
        Log::spy();

        $log = app(ActivityLogger::class)->record(ActivityAction::Login);

        $this->assertNull($log);
        $this->assertSame(0, ActivityLog::count());
    }
}
