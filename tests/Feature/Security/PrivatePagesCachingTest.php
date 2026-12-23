<?php

namespace Tests\Feature\Security;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Après la déconnexion, le bouton Retour ne doit réafficher aucune page privée : toutes les pages
 * d'un compte connecté, administration comprise, interdisent la mise en cache (`no-store`).
 */
class PrivatePagesCachingTest extends TestCase
{
    use RefreshDatabase;

    public function test_connected_pages_forbid_caching(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->create();
        $this->actingAs($user);

        foreach ([
            route('dashboard'),
            route('profile'),
            route('documents.index'),
            route('documents.show', $document),
            route('credits.index'),
            route('assistant'),
        ] as $url) {
            $response = $this->get($url)->assertOk();

            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $url);
        }
    }

    public function test_the_email_verification_page_forbids_caching(): void
    {
        $this->actingAs(User::factory()->unverified()->create());

        $response = $this->get(route('verification.notice'))->assertOk();

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_admin_pages_forbid_caching(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['admin.index', 'admin.users.index', 'admin.documents.index', 'admin.purchases.index', 'admin.activity.index'] as $routeName) {
            $response = $this->get(route($routeName))->assertOk();

            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'), $routeName);
        }
    }

    public function test_a_private_page_is_refused_after_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('logout'));
        $this->app['auth']->forgetGuards();

        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
