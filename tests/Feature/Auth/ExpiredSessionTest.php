<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Une action lancée depuis une page restée ouverte alors que la session a expiré, ou a été fermée
 * dans un autre onglet, mène à la connexion avec une explication. Le message passe par l'adresse
 * (`?session=expiree`) et non par la session : le navigateur suit la redirection une première fois
 * dans la requête Livewire (fetch), puis Livewire recharge la page, ce qui consommerait un message flash.
 */
class ExpiredSessionTest extends TestCase
{
    use RefreshDatabase;

    private const string MESSAGE = 'Votre session a expiré. Reconnectez-vous pour continuer.';

    public function test_a_livewire_action_after_logout_leads_to_the_login_page_with_an_explanation(): void
    {
        $user = User::factory()->create();
        $snapshot = $this->profileSnapshot($user);

        $this->logOut();

        // Comme le navigateur : corps JSON, sans en-tête « Accept: application/json ».
        $payload = (string) json_encode(['components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => ['name' => 'Nom après déconnexion'],
            'calls' => [['method' => 'save', 'params' => [], 'metadata' => []]],
        ]]]);
        $response = $this->call('POST', app('livewire')->getUpdateUri(), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LIVEWIRE' => '1',
            'HTTP_REFERER' => route('profile'),
        ], content: $payload);

        $response->assertRedirect(route('login', ['session' => 'expiree']));
        $this->assertNotSame('Nom après déconnexion', $user->refresh()->name);

        $this->followingRedirectsTo($response)->assertSee(self::MESSAGE);
    }

    public function test_a_form_sent_after_logout_leads_to_the_login_page_with_an_explanation(): void
    {
        $this->post(route('logout'))
            ->assertRedirect(route('login', ['session' => 'expiree']));
    }

    public function test_after_logging_in_again_the_user_returns_to_the_page_they_were_on(): void
    {
        $this->withHeaders(['Referer' => route('profile')])->post(route('logout'));

        $this->assertSame(route('profile'), session('url.intended'));
    }

    public function test_a_first_visit_to_a_protected_page_shows_no_expiry_message(): void
    {
        $this->get(route('documents.index'))->assertRedirect(route('login'));

        $this->get(route('login'))->assertOk()->assertDontSee(self::MESSAGE);
    }

    public function test_the_login_page_explains_an_expired_session(): void
    {
        $this->get(route('login', ['session' => 'expiree']))
            ->assertOk()
            ->assertSee(self::MESSAGE)
            ->assertSee('role="alert"', false);
    }

    public function test_any_other_value_of_the_parameter_is_ignored(): void
    {
        $this->get(route('login', ['session' => '<script>']))
            ->assertOk()
            ->assertDontSee(self::MESSAGE)
            ->assertDontSee('<script>', false);
    }

    private function followingRedirectsTo(TestResponse $response): TestResponse
    {
        return $this->get((string) $response->headers->get('Location'));
    }

    private function logOut(): void
    {
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    /**
     * Snapshot du formulaire de profil tel que le navigateur le reçoit.
     *
     * @return array<string, mixed>
     */
    private function profileSnapshot(User $user): array
    {
        $html = $this->actingAs($user)->get(route('profile'))->assertOk()->getContent();

        preg_match_all('/wire:snapshot="([^"]+)"/', (string) $html, $matches);

        foreach ($matches[1] as $encoded) {
            /** @var array<string, mixed> $snapshot */
            $snapshot = json_decode(html_entity_decode($encoded, ENT_QUOTES), true);

            if (($snapshot['memo']['name'] ?? null) === 'profile.update-profile') {
                return $snapshot;
            }
        }

        $this->fail('Formulaire de profil introuvable dans la page.');
    }
}
