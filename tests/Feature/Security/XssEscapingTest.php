<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XssEscapingTest extends TestCase
{
    use RefreshDatabase;

    private const string PAYLOAD = '<script>alert("xss")</script><img src=x onerror=alert(1)>';

    public function test_a_malicious_name_is_escaped_on_the_profile_page(): void
    {
        $user = User::factory()->create(['name' => self::PAYLOAD]);

        $this->actingAs($user)
            ->get(route('profile'))
            ->assertOk()
            ->assertDontSee(self::PAYLOAD, false)
            ->assertDontSee('<img src=x', false)
            ->assertSee(e(self::PAYLOAD), false);
    }

    public function test_a_malicious_name_is_escaped_on_the_dashboard(): void
    {
        $user = User::factory()->create(['name' => self::PAYLOAD]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(self::PAYLOAD, false)
            ->assertDontSee('<img src=x', false)
            ->assertSee(e(self::PAYLOAD), false);
    }
}
