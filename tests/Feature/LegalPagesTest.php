<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OfferCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Pages légales (tâche 14.2) : publiques, honnêtes sur la démonstration, et dont les noms,
 * prix et coordonnées viennent de la configuration.
 */
class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    private const ROUTES = [
        'legal.notice' => 'Mentions légales',
        'legal.terms' => 'Conditions générales de vente',
        'legal.privacy' => 'Politique de confidentialité',
        'legal.cookies' => 'Cookies',
    ];

    /**
     * @return array<string, array{string, string}>
     */
    public static function pages(): array
    {
        $pages = [];

        foreach (self::ROUTES as $route => $title) {
            $pages[$route] = [$route, $title];
        }

        return $pages;
    }

    #[DataProvider('pages')]
    public function test_a_guest_reads_the_page_without_logging_in(string $route, string $title): void
    {
        $response = $this->get(route($route))
            ->assertOk()
            ->assertSee('<title>'.$title.' — '.config('app.name').'</title>', false)
            ->assertSee('Projet de démonstration')
            ->assertSee(config('billing.seller.name'))
            ->assertSee('aucun paiement réel n’est prélevé');

        $this->assertSame(1, substr_count((string) $response->getContent(), '<h1'));
    }

    #[DataProvider('pages')]
    public function test_logged_in_users_read_the_page_too(string $route, string $title): void
    {
        foreach ([User::factory()->create(), User::factory()->unverified()->create()] as $user) {
            $this->actingAs($user)->get(route($route))->assertOk()->assertSee($title);
        }
    }

    #[DataProvider('pages')]
    public function test_the_footer_links_to_every_legal_page(string $route, string $title): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder(['<footer', 'href="'.route($route).'"', $title, '</footer>'], false);
    }

    public function test_the_notice_names_the_publisher_and_the_host_from_the_configuration(): void
    {
        config()->set('legal.publisher.name', 'Personne d’essai');
        config()->set('legal.host.name', 'Hébergeur d’essai');
        config()->set('legal.host.phone', '+33 0 00 00 00 00');

        $this->get(route('legal.notice'))
            ->assertOk()
            ->assertSee('Personne d’essai')
            ->assertSee('Directeur de la publication')
            ->assertSee('Hébergeur d’essai')
            ->assertSee('+33 0 00 00 00 00');
    }

    #[DataProvider('pages')]
    public function test_no_email_address_is_published(string $route, string $title): void
    {
        $text = $this->visibleText($this->get(route($route))->assertOk());

        $this->assertStringContainsString($title, $text);
        $this->assertDoesNotMatchRegularExpression('/[\w.+-]+@[\w-]+\.\w+/u', $text);
    }

    public function test_the_privacy_policy_gives_the_configured_contact_address(): void
    {
        config()->set('legal.contact_address', 'Adresse d’essai');

        $this->get(route('legal.privacy'))->assertOk()->assertSee('Adresse d’essai');
    }

    public function test_the_privacy_policy_states_the_real_processing(): void
    {
        config()->set('logging.default', 'daily');
        config()->set('logging.channels.daily.max_files', 9);

        $text = $this->visibleText($this->get(route('legal.privacy'))->assertOk());

        foreach (['Brevo', "10\u{00A0}ans", "12\u{00A0}mois", "9\u{00A0}jours", 'aucun service d’IA tiers', 'aperçu', 'journalisés', 'CNIL'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_the_privacy_policy_promises_no_log_rotation_that_is_not_configured(): void
    {
        config()->set('logging.default', 'stack');
        config()->set('logging.channels.stack.channels', ['single']);

        $text = $this->visibleText($this->get(route('legal.privacy'))->assertOk());

        $this->assertStringContainsString('sans suppression automatique pour l’application', $text);
    }

    public function test_uneven_durations_and_rates_are_not_truncated(): void
    {
        config()->set('session.lifetime', 90);
        config()->set('billing.vat_rate_bp', 550);

        $this->assertStringContainsString("90\u{00A0}minutes", $this->visibleText($this->get(route('legal.cookies'))->assertOk()));
        $this->assertStringContainsString("5,5\u{00A0}%", $this->visibleText($this->get(route('legal.terms'))->assertOk()));
    }

    public function test_the_terms_take_their_offers_from_the_catalog(): void
    {
        config()->set('billing.packs', ['pack-test' => ['label' => 'Pack d’essai', 'requests' => 40, 'price_cents' => 1234]]);
        config()->set('billing.subscription.price_cents', 4567);
        config()->set('billing.free_requests', 37);

        $response = $this->get(route('legal.terms'))
            ->assertOk()
            ->assertSee('professionnels')
            ->assertSee("37\u{00A0}requêtes offertes")
            ->assertDontSee('Pack de 50 requêtes');

        foreach (app(OfferCatalog::class)->all() as $offer) {
            $response->assertSee($offer->label)->assertSee($offer->formattedPrice());
        }
    }

    public function test_the_cookie_page_lists_the_cookies_of_the_application(): void
    {
        $this->get(route('legal.cookies'))
            ->assertOk()
            ->assertSee(config('session.cookie'))
            ->assertSee('XSRF-TOKEN')
            ->assertSee('remember_web_')
            ->assertSee('theme')
            ->assertSee('sidebar')
            ->assertSee('aucun bandeau');
    }

    public function test_the_registration_page_links_to_the_privacy_policy_and_the_terms(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('href="'.route('legal.privacy').'"', false)
            ->assertSee('href="'.route('legal.terms').'"', false);
    }

    private function visibleText(TestResponse $response): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $response->getContent());

        return html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5);
    }
}
