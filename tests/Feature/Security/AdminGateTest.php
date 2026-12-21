<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AdminGateTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_regular_user_is_refused_the_admin_area(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->create())->denies('access-admin'));
    }

    public function test_an_inactive_admin_is_refused_the_admin_area(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->admin()->inactive()->create())->denies('access-admin'));
    }

    public function test_an_active_admin_is_allowed_in_the_admin_area(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->admin()->create())->allows('access-admin'));
    }

    public function test_a_guest_is_refused_the_admin_area(): void
    {
        $this->assertTrue(Gate::denies('access-admin'));
    }
}
