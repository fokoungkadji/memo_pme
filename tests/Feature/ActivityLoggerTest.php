<?php

namespace Tests\Feature;

use App\Enums\ActivityAction;
use App\Enums\ActivityChannel;
use App\Enums\ActivitySubject;
use App\Models\ActivityLog;
use App\Models\Document;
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

    public function test_an_action_outside_an_http_request_has_no_channel(): void
    {
        $log = app(ActivityLogger::class)->record(ActivityAction::AdminUserPromoted);

        $this->assertNull($log?->channel);
    }

    public function test_an_action_made_on_the_site_is_recorded_with_the_web_channel(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'));

        $this->assertSame(ActivityChannel::Web, ActivityLog::query()->where('action', ActivityAction::Logout->value)->sole()->channel);
    }

    public function test_it_records_an_action_without_user(): void
    {
        $log = app(ActivityLogger::class)->record(ActivityAction::LoginFailed);

        $this->assertNull($log?->user_id);
        $this->assertSame(ActivityAction::LoginFailed, $log?->action);
    }

    public function test_it_records_the_user_targeted_by_the_action(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $log = app(ActivityLogger::class)->record(ActivityAction::AdminUserDeactivated, $admin, $target);

        $this->assertDatabaseHas('activity_logs', [
            'id' => $log?->id,
            'user_id' => $admin->id,
            'action' => 'admin.user_deactivated',
            'subject_type' => 'user',
            'subject_id' => $target->id,
        ]);
        $this->assertSame(ActivitySubject::User, $log?->subject_type);
    }

    public function test_it_records_the_document_targeted_by_the_action(): void
    {
        $admin = User::factory()->admin()->create();
        $document = Document::factory()->create();

        $log = app(ActivityLogger::class)->record(ActivityAction::AdminDocumentViewed, $admin, $document);

        $this->assertDatabaseHas('activity_logs', [
            'id' => $log?->id,
            'subject_type' => 'document',
            'subject_id' => $document->id,
        ]);
    }

    public function test_an_action_without_target_has_no_subject(): void
    {
        $log = app(ActivityLogger::class)->record(ActivityAction::Login, User::factory()->create());

        $this->assertNull($log?->subject_type);
        $this->assertNull($log?->subject_id);
    }

    public function test_the_subject_is_kept_after_the_target_is_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();
        $log = app(ActivityLogger::class)->record(ActivityAction::AdminUserDeleted, $admin, $target);

        $target->delete();

        $this->assertDatabaseHas('activity_logs', ['id' => $log?->id, 'subject_type' => 'user', 'subject_id' => $target->id]);
    }

    public function test_the_subject_cannot_be_mass_assigned(): void
    {
        $log = new ActivityLog(['action' => ActivityAction::Login, 'subject_type' => 'user', 'subject_id' => 1]);

        $this->assertNull($log->subject_type);
        $this->assertNull($log->subject_id);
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

    public function test_a_document_target_keeps_its_title_at_the_time_of_the_action(): void
    {
        $document = Document::factory()->create(['title' => 'Contrat 2026']);

        $log = app(ActivityLogger::class)->record(ActivityAction::DocumentUpload, $document->user, $document);
        $document->forceFill(['title' => 'Contrat renommé'])->save();

        $this->assertSame('Contrat 2026', $log?->fresh()?->subject_label);
    }

    public function test_an_account_target_keeps_no_label(): void
    {
        $log = app(ActivityLogger::class)->record(ActivityAction::AdminUserDeactivated, User::factory()->admin()->create(), User::factory()->create());

        $this->assertNull($log?->subject_label);
    }

    public function test_the_label_cannot_be_mass_assigned(): void
    {
        $this->assertNull((new ActivityLog(['subject_label' => 'Faux']))->subject_label);
    }
}
