<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Droits de l'espace d'administration sur les comptes : un administrateur actif agit
 * sur les autres comptes, jamais sur le sien ; un utilisateur normal ou un
 * administrateur désactivé n'a aucun droit.
 */
class UserPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_admin_can_manage_another_account(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();

        $this->assertTrue($admin->can('viewAny', User::class));
        $this->assertTrue($admin->can('view', $account));
        $this->assertTrue($admin->can('deactivate', $account));
        $this->assertTrue($admin->can('delete', $account));
        $this->assertFalse($admin->can('reactivate', $account), 'Un compte actif ne se réactive pas.');
    }

    public function test_an_active_admin_can_reactivate_an_inactive_account(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->inactive()->create();

        $this->assertTrue($admin->can('reactivate', $account));
        $this->assertFalse($admin->can('deactivate', $account), 'Un compte désactivé ne se désactive pas.');
    }

    public function test_an_admin_can_manage_another_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $otherAdmin = User::factory()->admin()->create();

        $this->assertTrue($admin->can('deactivate', $otherAdmin));
        $this->assertTrue($admin->can('delete', $otherAdmin));
    }

    public function test_an_admin_cannot_deactivate_or_delete_their_own_account(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->admin()->create();

        $this->assertTrue($admin->can('view', $admin));
        $this->assertFalse($admin->can('deactivate', $admin));
        $this->assertFalse($admin->can('delete', $admin));
    }

    public function test_a_regular_user_has_no_right_on_any_account(): void
    {
        $user = User::factory()->create();
        $account = User::factory()->inactive()->create();

        foreach (['view', 'deactivate', 'reactivate', 'delete'] as $ability) {
            $this->assertFalse($user->can($ability, $account), $ability);
            $this->assertFalse($user->can($ability, $user), $ability.' sur soi-même');
        }
        $this->assertFalse($user->can('viewAny', User::class));
    }

    public function test_an_inactive_admin_has_no_right(): void
    {
        $inactiveAdmin = User::factory()->admin()->inactive()->create();
        $account = User::factory()->inactive()->create();

        foreach (['view', 'deactivate', 'reactivate', 'delete'] as $ability) {
            $this->assertFalse($inactiveAdmin->can($ability, $account), $ability);
        }
        $this->assertFalse($inactiveAdmin->can('viewAny', User::class));
    }
}
