<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Exceptions\LastAdminException;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LastAdminProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_last_active_admin_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->inactive()->create();

        $this->expectException(LastAdminException::class);

        try {
            $admin->delete();
        } finally {
            $this->assertDatabaseHas('users', ['id' => $admin->id]);
        }
    }

    public function test_an_admin_can_be_deleted_when_another_active_admin_exists(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $admin->delete();

        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
    }

    public function test_the_last_active_admin_cannot_be_deactivated(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(LastAdminException::class);

        try {
            $admin->forceFill(['is_active' => false])->save();
        } finally {
            $this->assertDatabaseHas('users', ['id' => $admin->id, 'is_active' => true]);
        }
    }

    public function test_the_last_active_admin_cannot_be_demoted(): void
    {
        $admin = User::factory()->admin()->create();

        $this->expectException(LastAdminException::class);

        try {
            $admin->forceFill(['role' => UserRole::User])->save();
        } finally {
            $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
        }
    }

    public function test_an_admin_can_be_deactivated_when_another_active_admin_exists(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $admin->forceFill(['is_active' => false])->save();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'is_active' => false]);
    }

    public function test_other_changes_to_the_last_admin_are_allowed(): void
    {
        $admin = User::factory()->admin()->create();

        $admin->forceFill(['name' => 'Nouveau nom'])->save();

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'name' => 'Nouveau nom']);
    }

    public function test_regular_users_and_inactive_admins_can_be_deleted(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $user = User::factory()->create();

        $inactiveAdmin->delete();
        $user->delete();

        $this->assertDatabaseMissing('users', ['id' => $inactiveAdmin->id]);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
