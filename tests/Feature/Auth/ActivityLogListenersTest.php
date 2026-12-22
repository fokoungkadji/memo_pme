<?php

namespace Tests\Feature\Auth;

use App\Enums\ActivityAction;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Profile\DeleteAccount;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityLogListenersTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG_PASSWORD = 'Motdepasse123';

    public function test_a_successful_login_is_logged(): void
    {
        $user = User::factory()->create(['email' => 'awa@example.com']);

        $this->attemptLogin('awa@example.com', 'password');

        $log = $this->singleLog(ActivityAction::Login);
        $this->assertSame($user->id, $log->user_id);
        $this->assertNotEmpty($log->ip_address);
    }

    public function test_a_logout_is_logged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'));

        $log = $this->singleLog(ActivityAction::Logout);
        $this->assertSame($user->id, $log->user_id);
        $this->assertNotEmpty($log->ip_address);
    }

    public function test_a_registration_is_logged(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Awa Ndiaye')
            ->set('email', 'awa@example.com')
            ->set('password', self::STRONG_PASSWORD)
            ->set('password_confirmation', self::STRONG_PASSWORD)
            ->call('register');

        $log = $this->singleLog(ActivityAction::Register);
        $this->assertSame(User::where('email', 'awa@example.com')->value('id'), $log->user_id);
        $this->assertNotEmpty($log->ip_address);
    }

    public function test_a_failed_login_keeps_the_user_id_when_the_email_exists(): void
    {
        $user = User::factory()->create(['email' => 'awa@example.com']);

        $this->attemptLogin('awa@example.com', 'mauvais-mot-de-passe');

        $log = $this->singleLog(ActivityAction::LoginFailed);
        $this->assertSame($user->id, $log->user_id);
        $this->assertNotEmpty($log->ip_address);
    }

    public function test_a_failed_login_is_logged_without_user_for_an_unknown_email(): void
    {
        $this->attemptLogin('inconnu@example.com', 'mauvais-mot-de-passe');

        $this->assertNull($this->singleLog(ActivityAction::LoginFailed)->user_id);
    }

    public function test_a_correct_password_on_a_deactivated_account_is_logged_as_inactive(): void
    {
        $user = User::factory()->create(['email' => 'awa@example.com', 'is_active' => false]);

        $this->attemptLogin('awa@example.com', 'password');

        $log = $this->singleLog(ActivityAction::LoginInactive);
        $this->assertSame($user->id, $log->user_id);
        $this->assertNotEmpty($log->ip_address);
        $this->assertGuest();
        $this->assertSame(0, ActivityLog::where('action', ActivityAction::LoginFailed)->count());
    }

    public function test_a_wrong_password_on_a_deactivated_account_is_logged_as_failed_not_inactive(): void
    {
        User::factory()->create(['email' => 'awa@example.com', 'is_active' => false]);

        $this->attemptLogin('awa@example.com', 'mauvais-mot-de-passe');

        $this->singleLog(ActivityAction::LoginFailed);
        $this->assertSame(0, ActivityLog::where('action', ActivityAction::LoginInactive)->count());
    }

    public function test_the_attempted_password_is_never_stored(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        $this->attemptLogin('awa@example.com', 'Secret-tentative-42');

        $dump = json_encode(ActivityLog::all()->toArray());
        $this->assertStringNotContainsString('Secret-tentative-42', $dump);
    }

    public function test_a_lockout_is_logged_when_the_rate_limit_triggers(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->attemptLogin('awa@example.com', 'mauvais-mot-de-passe');
        }
        $this->assertSame(0, ActivityLog::where('action', ActivityAction::LoginLocked)->count());

        $this->attemptLogin('awa@example.com', 'password');

        $log = $this->singleLog(ActivityAction::LoginLocked);
        $this->assertNull($log->user_id);
        $this->assertNotEmpty($log->ip_address);
        $this->assertSame(5, ActivityLog::where('action', ActivityAction::LoginFailed)->count());
    }

    public function test_repeated_blocked_attempts_log_a_single_lockout_per_window(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->attemptLogin('awa@example.com', 'mauvais-mot-de-passe');
        }
        for ($attempt = 1; $attempt <= 10; $attempt++) {
            $this->attemptLogin('awa@example.com', 'password');
        }

        $this->singleLog(ActivityAction::LoginLocked);
    }

    public function test_a_bot_rotating_emails_cannot_flood_the_journal(): void
    {
        for ($attempt = 1; $attempt <= 60; $attempt++) {
            $this->attemptLogin("inconnu{$attempt}@example.com", 'mauvais-mot-de-passe');
        }

        $this->assertSame(20, ActivityLog::where('action', ActivityAction::LoginFailed)->count());
        $this->assertSame(1, ActivityLog::where('action', ActivityAction::LoginLocked)->count());
    }

    public function test_a_login_with_remember_me_ticked_is_logged(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        Livewire::test(Login::class)
            ->set('email', 'awa@example.com')
            ->set('password', 'password')
            ->set('remember', true)
            ->call('login');

        $this->singleLog(ActivityAction::Login);
    }

    public function test_a_session_restored_from_the_remember_me_cookie_is_not_logged(): void
    {
        $user = User::factory()->create(['remember_token' => 'jeton-de-test']);
        $hash = hash_hmac('sha256', $user->password, config('app.key'));
        $recaller = Auth::guard('web')->getRecallerName();

        $this->withCookie($recaller, "{$user->id}|jeton-de-test|{$hash}")
            ->get(route('dashboard'))
            ->assertOk();

        $this->assertSame(0, ActivityLog::count());
    }

    public function test_deleting_an_account_does_not_break_or_leave_an_orphan_logout(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', 'password')
            ->call('delete');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertSame(0, ActivityLog::where('action', ActivityAction::Logout)->count());
    }

    private function attemptLogin(string $email, string $password): void
    {
        Livewire::test(Login::class)
            ->set('email', $email)
            ->set('password', $password)
            ->call('login');
    }

    private function singleLog(ActivityAction $action): ActivityLog
    {
        $logs = ActivityLog::where('action', $action)->get();
        $this->assertCount(1, $logs);

        return $logs->first();
    }
}
