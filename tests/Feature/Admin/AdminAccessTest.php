<?php

namespace Tests\Feature\Admin;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Chaque page de l'espace d'administration est réservée aux administrateurs actifs
 * dont l'email est validé. Une requête par cas (Livewire ne rend ses scripts qu'une
 * fois par test).
 */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function adminPages(): array
    {
        return [
            'tableau de bord' => ['admin.index', 'Administration'],
            'utilisateurs' => ['admin.users.index', 'Utilisateurs'],
            'fiche utilisateur' => ['admin.users.show', 'Fiche utilisateur'],
            'documents' => ['admin.documents.index', 'Tous les documents'],
            'détail document' => ['admin.documents.show', 'Document'],
            'tarifs IA' => ['admin.ai-pricing.index', 'Tarifs de l’IA'],
            'coûts IA' => ['admin.ai-costs.index', 'Coûts de l’IA'],
            'journal' => ['admin.activity.index', 'Journal d’activité'],
        ];
    }

    /**
     * Les mêmes pages, sans le texte attendu (tests de refus d'accès).
     *
     * @return array<string, array{string}>
     */
    public static function adminRoutes(): array
    {
        return array_map(fn (array $page): array => [$page[0]], self::adminPages());
    }

    private function pageUrl(string $routeName): string
    {
        return match ($routeName) {
            'admin.users.show' => route($routeName, User::factory()->create(['name' => 'Fiche utilisateur'])),
            'admin.documents.show' => route($routeName, Document::factory()->create(['title' => 'Document'])),
            default => route($routeName),
        };
    }

    #[DataProvider('adminPages')]
    public function test_an_active_admin_sees_the_page(string $routeName, string $expectedText): void
    {
        $admin = User::factory()->admin()->create();
        $url = $this->pageUrl($routeName);

        $this->actingAs($admin)
            ->get($url)
            ->assertOk()
            ->assertSee($expectedText)
            ->assertSee('href="'.route('admin.index').'" aria-current="page"', false);
    }

    #[DataProvider('adminRoutes')]
    public function test_a_regular_user_is_refused(string $routeName): void
    {
        $url = $this->pageUrl($routeName);

        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    #[DataProvider('adminRoutes')]
    public function test_a_guest_is_sent_to_the_login_page(string $routeName): void
    {
        $url = $this->pageUrl($routeName);

        $this->get($url)->assertRedirect(route('login'));
    }

    #[DataProvider('adminRoutes')]
    public function test_a_deactivated_admin_is_logged_out(string $routeName): void
    {
        $url = $this->pageUrl($routeName);

        $this->actingAs(User::factory()->admin()->inactive()->create())
            ->get($url)
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    #[DataProvider('adminRoutes')]
    public function test_an_admin_with_an_unverified_email_must_verify_it_first(string $routeName): void
    {
        $url = $this->pageUrl($routeName);

        $this->actingAs(User::factory()->admin()->unverified()->create())
            ->get($url)
            ->assertRedirect(route('verification.notice'));
    }

    public function test_an_unknown_account_or_document_gives_a_404(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.users.show', 999999))->assertNotFound();
        $this->actingAs($admin)->get(route('admin.documents.show', 999999))->assertNotFound();
        $this->actingAs($admin)->get('/administration/utilisateurs/abc')->assertNotFound();
        $this->actingAs($admin)->get('/administration/documents/'.str_repeat('9', 19))->assertNotFound();
    }

    public function test_the_admin_navigation_links_every_section(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.index'))
            ->assertSee('href="'.route('admin.users.index').'"', false)
            ->assertSee('href="'.route('admin.documents.index').'"', false)
            ->assertSee('href="'.route('admin.activity.index').'"', false);
    }
}
