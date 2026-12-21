<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_sees_the_presentation_and_the_login_and_register_buttons(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<html lang="fr"', false)
            ->assertSee(config('app.name'))
            ->assertSee('Posez vos questions à vos propres documents')
            ->assertSee(route('login'))
            ->assertSee(route('register'))
            ->assertSee('Se connecter')
            ->assertSee('Créer un compte')
            ->assertDontSee(route('documents.index'));
    }

    public function test_a_logged_in_user_goes_straight_to_their_documents(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee(route('documents.index'))
            ->assertSee('Accéder à mes documents')
            ->assertDontSee(route('login'))
            ->assertDontSee(route('register'));
    }

    public function test_the_page_shows_no_framework_or_version(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Laravel')
            ->assertDontSee(app()->version())
            ->assertDontSee('Documentation');
    }

    public function test_a_status_message_is_shown_when_there_is_one(): void
    {
        $this->withSession(['status' => 'Votre compte a été supprimé.'])
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Votre compte a été supprimé.');
    }

    public function test_the_error_pages_link_back_to_the_home_page(): void
    {
        $this->get('/page-qui-n-existe-pas')
            ->assertNotFound()
            ->assertSee('href="'.route('home').'"', false)
            ->assertSee('Retour à l’accueil');
    }
}
