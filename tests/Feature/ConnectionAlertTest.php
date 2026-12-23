<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Message de problème de connexion (réseau coupé, délai, erreur serveur) : le composant est présent
 * sur toutes les pages Livewire, masqué par défaut, et le gestionnaire JavaScript porte les textes
 * français. Le comportement dans le navigateur est vérifié à la main dans Chrome (hors ligne).
 */
class ConnectionAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_alert_is_rendered_hidden_on_guest_pages(): void
    {
        foreach (['login', 'register', 'password.request'] as $routeName) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertSee('x-data="connectionAlert"', false)
                ->assertSee('x-cloak', false)
                ->assertSee('role="alert"', false);
        }
    }

    public function test_the_alert_is_rendered_on_connected_pages(): void
    {
        $this->actingAs(User::factory()->create());

        foreach (['documents.index', 'profile', 'credits.index'] as $routeName) {
            $this->get(route($routeName))
                ->assertOk()
                ->assertSee('x-data="connectionAlert"', false);
        }
    }

    public function test_the_script_carries_the_french_messages_and_replaces_livewire_dialogs(): void
    {
        $script = (string) file_get_contents(resource_path('js/app.js'));

        $this->assertStringContainsString('Connexion perdue. Vérifiez votre réseau, puis réessayez.', $script);
        $this->assertStringContainsString('Votre session a expiré. Rechargez la page, puis réessayez.', $script);
        $this->assertStringContainsString('Livewire.interceptRequest', $script);
        $this->assertStringContainsString('preventDefault()', $script);
        $this->assertStringContainsString('releaseLoadingState', $script);
    }
}
