<?php

namespace Tests\Feature\Security;

use App\Enums\Theme;
use App\Models\Purchase;
use App\Models\User;
use Tests\TestCase;

class MassAssignmentTest extends TestCase
{
    public function test_payment_fields_of_a_purchase_cannot_be_mass_assigned(): void
    {
        $fillable = (new Purchase)->getFillable();

        foreach (['status', 'paid_at', 'credits', 'amount_cents', 'user_id'] as $field) {
            $this->assertNotContains($field, $fillable, "Purchase::\${$field} ne doit pas être assignable en masse.");
        }
    }

    public function test_role_and_activation_of_a_user_cannot_be_mass_assigned(): void
    {
        $user = new User(['name' => 'Awa', 'role' => 'admin', 'is_active' => false, 'email_verified_at' => now()]);

        $this->assertArrayNotHasKey('role', $user->getAttributes());
        $this->assertArrayNotHasKey('is_active', $user->getAttributes());
        $this->assertArrayNotHasKey('email_verified_at', $user->getAttributes());
    }

    /**
     * Le thème n'est écrit que par ThemeController, après validation de la valeur.
     */
    public function test_the_theme_of_a_user_cannot_be_mass_assigned(): void
    {
        $user = new User(['name' => 'Awa', 'theme' => 'dark']);

        $this->assertSame(Theme::System, $user->theme);
        $this->assertNotContains('theme', $user->getFillable());
    }
}
