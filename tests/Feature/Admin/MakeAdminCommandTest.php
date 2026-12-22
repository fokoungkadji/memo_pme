<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_gives_the_admin_role_to_an_existing_account(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);

        $this->artisan('memo:make-admin', ['email' => 'alice@example.com'])
            ->expectsOutputToContain('alice@example.com est maintenant administrateur.')
            ->assertSuccessful();

        $this->assertSame(UserRole::Admin, $user->fresh()?->role);
    }

    public function test_the_promotion_is_logged_with_the_account_as_target(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);

        $this->artisan('memo:make-admin', ['email' => 'alice@example.com'])->assertSuccessful();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => null,
            'action' => ActivityAction::AdminUserPromoted->value,
            'subject_type' => 'user',
            'subject_id' => $user->id,
        ]);
    }

    public function test_the_email_is_matched_without_case_or_surrounding_spaces(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);

        $this->artisan('memo:make-admin', ['email' => '  Alice@Example.COM '])->assertSuccessful();

        $this->assertSame(UserRole::Admin, $user->fresh()?->role);
    }

    public function test_an_unknown_email_is_refused(): void
    {
        $this->artisan('memo:make-admin', ['email' => 'inconnu@example.com'])
            ->expectsOutputToContain('Aucun compte n’utilise l’adresse inconnu@example.com.')
            ->assertFailed();

        $this->assertSame(0, ActivityLog::count());
    }

    public function test_a_deactivated_account_is_refused(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'alice@example.com']);

        $this->artisan('memo:make-admin', ['email' => 'alice@example.com'])
            ->expectsOutputToContain('Ce compte est désactivé')
            ->assertFailed();

        $this->assertSame(UserRole::User, $user->fresh()?->role);
    }

    public function test_an_account_with_an_unverified_email_is_refused(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'alice@example.com']);

        $this->artisan('memo:make-admin', ['email' => 'alice@example.com'])
            ->expectsOutputToContain('n’a pas encore validé son adresse email')
            ->assertFailed();

        $this->assertSame(UserRole::User, $user->fresh()?->role);
    }

    public function test_an_account_that_is_already_admin_is_left_unchanged(): void
    {
        User::factory()->admin()->create(['email' => 'alice@example.com']);

        $this->artisan('memo:make-admin', ['email' => 'alice@example.com'])
            ->expectsOutputToContain('alice@example.com est déjà administrateur.')
            ->assertSuccessful();

        $this->assertSame(0, ActivityLog::count());
    }

    public function test_the_new_admin_can_open_the_administration(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);

        $this->artisan('memo:make-admin', ['email' => 'alice@example.com'])->assertSuccessful();

        $this->actingAs($user->fresh() ?? $user)->get(route('admin.index'))->assertOk();
    }
}
