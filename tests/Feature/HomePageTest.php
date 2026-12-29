<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\OfferCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Page d'accueil (tâche 14.1) : présentation publique, adaptée au visiteur, dont les
 * offres, les limites de dépôt et le vendeur viennent de la configuration.
 */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_sees_the_presentation_and_the_login_and_register_buttons(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<html lang="fr"', false)
            ->assertSee('Posez vos questions à vos propres documents')
            ->assertSee('href="'.route('register').'"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('Créer un compte')
            ->assertSee('Se connecter')
            ->assertDontSee('href="'.route('assistant').'"', false)
            ->assertDontSee('href="'.route('dashboard').'"', false);
    }

    public function test_a_logged_in_user_is_offered_the_assistant_and_the_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('assistant').'"', false)
            ->assertSee('Ouvrir l’assistant')
            ->assertSee('href="'.route('dashboard').'"', false)
            ->assertSee('href="'.route('credits.index').'"', false)
            ->assertDontSee('href="'.route('register').'"', false)
            ->assertDontSee('href="'.route('login').'"', false);
    }

    public function test_an_unverified_user_is_asked_to_verify_their_email(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('verification.notice').'"', false)
            ->assertSee('Valider mon adresse email')
            ->assertDontSee('aria-label="Compte"', false)
            ->assertDontSee('href="'.route('assistant').'"', false)
            ->assertDontSee('href="'.route('credits.index').'"', false);
    }

    public function test_the_page_has_one_main_title_and_its_sections(): void
    {
        $response = $this->get(route('home'))->assertOk();

        $this->assertSame(1, substr_count((string) $response->getContent(), '<h1'));
        $response->assertSeeInOrder(['id="contenu"', '<h1', 'Comment ça marche', 'Vos données', 'Offres', '<footer'], false);
    }

    public function test_every_offer_of_the_catalog_is_shown_with_its_configured_price(): void
    {
        config()->set('billing.packs', ['pack-test' => ['label' => 'Pack d’essai', 'requests' => 40, 'price_cents' => 1234]]);
        config()->set('billing.subscription.price_cents', 4567);
        config()->set('billing.subscription.requests_per_period', 1500);

        $response = $this->get(route('home'))->assertOk();

        foreach (app(OfferCatalog::class)->all() as $offer) {
            $response->assertSee($offer->label)->assertSee($offer->formattedPrice());
        }

        $response->assertSee("12,34\u{00A0}€")
            ->assertSee("45,67\u{00A0}€")
            ->assertSee("1\u{202F}500")
            ->assertDontSee('Pack de 50 requêtes');
    }

    public function test_the_free_requests_and_upload_limits_come_from_the_configuration(): void
    {
        config()->set('billing.free_requests', 37);
        config()->set('documents.max_size_kb', 2048);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee("37\u{00A0}requêtes offertes")
            ->assertSee("2\u{00A0}Mo")
            ->assertSee('PDF, DOCX ou TXT');
    }

    public function test_the_page_warns_about_the_response_time_and_labels_its_example_as_fictional(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('elle peut mettre près d’une minute à commencer')
            ->assertSee('Exemple avec un document fictif')
            ->assertSee('Ébénisterie Marnavelle (fictive)');
    }

    public function test_the_page_has_a_title_a_description_and_sharing_tags(): void
    {
        $response = $this->get(route('home'))->assertOk();
        $title = 'Assistant documentaire pour PME — '.config('app.name');

        $response->assertSee('<title>'.$title.'</title>', false)
            ->assertSee('<meta name="description" content="', false)
            ->assertSee('<meta property="og:title" content="'.$title.'">', false)
            ->assertSee('<meta property="og:description" content="', false)
            ->assertSee('<meta property="og:url" content="'.url('/').'">', false)
            ->assertSee('<meta property="og:type" content="website">', false)
            ->assertSee('<meta property="og:locale" content="fr_FR">', false)
            ->assertSee('<meta name="twitter:card" content="summary">', false)
            ->assertSee('<link rel="canonical" href="'.url('/').'">', false);
    }

    public function test_the_sharing_address_comes_from_the_configuration_not_from_the_request_host(): void
    {
        config()->set('app.url', 'https://memo.example.test');

        $this->get('http://hote-forge.example.test/')
            ->assertOk()
            ->assertSee('<link rel="canonical" href="https://memo.example.test">', false)
            ->assertSee('<meta property="og:url" content="https://memo.example.test">', false);
    }

    public function test_the_subscription_period_comes_from_the_configuration(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('par mois')->assertDontSee('tous les');

        config()->set('billing.subscription.period_months', 3);

        $this->get(route('home'))->assertOk()->assertSee("tous les 3\u{00A0}mois")->assertDontSee('par mois');
    }

    public function test_the_page_does_not_promise_a_source_under_every_answer(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('chaque réponse indique')
            ->assertSee('ceux que l’assistant cite, ou à défaut ceux qu’il a consultés');
    }

    public function test_the_theme_picker_can_say_that_the_choice_was_not_saved(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('data-theme-status', false);
    }

    public function test_the_footer_names_the_fictional_seller_and_says_it_is_a_demonstration(): void
    {
        config()->set('billing.seller.name', 'Vendeur d’essai (société fictive)');

        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder(['<footer', 'Vendeur d’essai (société fictive)', 'Projet de démonstration', '</footer>'], false);
    }

    public function test_the_legal_links_are_hidden_while_their_pages_do_not_exist(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Informations légales')
            ->assertDontSee('Mentions légales')
            ->assertDontSee('Politique de confidentialité');
    }

    public function test_a_legal_link_appears_as_soon_as_its_route_exists(): void
    {
        Route::get('/mentions-legales-test', fn () => '')->name('legal.notice');
        Route::getRoutes()->refreshNameLookups();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Informations légales')
            ->assertSee('href="'.route('legal.notice').'"', false)
            ->assertSee('Mentions légales')
            ->assertDontSee('Politique de confidentialité');
    }

    public function test_the_page_offers_the_theme_choice_without_loading_livewire(): void
    {
        // Livewire garde en mémoire statique qu'un composant a été rendu par un test précédent.
        Livewire::flushState();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('data-standalone-theme-picker', false)
            ->assertSee('name="_token"', false)
            ->assertDontSee('livewire', false);
    }

    public function test_the_page_shows_no_framework_version_or_english_text(): void
    {
        $guest = $this->get(route('home'));
        $member = $this->actingAs(User::factory()->create())->get(route('home'));

        foreach ([$guest, $member] as $response) {
            $text = $this->visibleText($response->assertOk());

            $this->assertStringNotContainsString(app()->version(), $text);
            $this->assertDoesNotMatchRegularExpression(
                '/\b(Laravel|Documentation|Log in|Sign (in|up)|Register|Dashboard|Get started|Home|Pricing|Features|Upload|Privacy|Terms)\b/u',
                $text,
            );
        }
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

    private function visibleText(TestResponse $response): string
    {
        $html = preg_replace('#<(script|style)\b.*?</\1>#s', '', (string) $response->getContent());

        return html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5);
    }
}
