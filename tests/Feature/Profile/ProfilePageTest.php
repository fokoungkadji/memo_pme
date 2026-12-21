<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('profile'))->assertRedirect(route('login'));
    }

    public function test_inactive_accounts_are_logged_out(): void
    {
        $this->actingAs(User::factory()->inactive()->create())
            ->get(route('profile'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_profile_page_shows_the_three_sections(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('Informations personnelles')
            ->assertSee('Changer le mot de passe')
            ->assertSee('Supprimer mon compte');
    }
}
