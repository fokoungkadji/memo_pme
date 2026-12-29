<?php

namespace Tests\Feature\Admin;

use App\Enums\AiCostStatus;
use App\Enums\AnswerOutcome;
use App\Livewire\Admin\AiCostIndex;
use App\Models\AiPricing;
use App\Models\AiRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\MicroEuros;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Page admin « Coûts IA » (tâche 22.3). Le temps est figé au 29/12/2026 12:00 UTC (13:00 à Paris) :
 * la période par défaut est donc du 30/11/2026 au 29/12/2026.
 */
class AiCostPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-29 12:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
    }

    private function page(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->admin)->test(AiCostIndex::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function request(string $at = '2026-12-20 10:00:00', array $attributes = []): AiRequest
    {
        return AiRequest::factory()->create([
            'created_at' => CarbonImmutable::parse($at, 'UTC'),
            'model' => 'llama3.2',
            'input_tokens' => 1_200,
            'output_tokens' => 80,
            'estimated_cost_micros' => 640,
            'cost_status' => AiCostStatus::Computed,
            'status' => AnswerOutcome::Answered,
            ...$attributes,
        ]);
    }

    // --- Accès ---

    public function test_a_regular_user_cannot_open_the_component(): void
    {
        $this->page(User::factory()->create())->assertForbidden();
    }

    public function test_a_deactivated_administrator_cannot_open_the_component(): void
    {
        $this->page(User::factory()->admin()->inactive()->create())->assertForbidden();
    }

    public function test_an_administrator_opens_the_page_with_its_tab(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.ai-costs.index'))
            ->assertOk()
            ->assertSee('Coûts de l’IA')
            ->assertSee('aria-current="page"', false)
            ->assertSee(route('admin.ai-costs.index'), false);
    }

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->get(route('admin.ai-costs.index'))->assertRedirect(route('login'));
    }

    // --- Période ---

    public function test_the_default_period_is_the_last_thirty_days_in_paris_time(): void
    {
        $this->page()->assertSet('from', '2026-11-30')->assertSet('to', '2026-12-29');
    }

    public function test_requests_outside_the_period_are_left_out(): void
    {
        $this->request('2026-11-29 22:59:59', ['model' => 'trop-ancien']);
        $this->request('2026-11-29 23:00:00', ['model' => 'premier-jour']);

        $this->page()->assertSee('premier-jour')->assertDontSee('trop-ancien');
    }

    public function test_the_period_can_be_chosen_and_includes_its_last_day(): void
    {
        $this->request('2026-10-25 22:59:59', ['model' => 'dernier-jour']);
        $this->request('2026-10-25 23:00:00', ['model' => 'lendemain']);

        $this->page()->set('from', '2026-10-25')->set('to', '2026-10-25')
            ->assertSee('dernier-jour')
            ->assertDontSee('lendemain');
    }

    public function test_a_period_over_a_year_is_capped_and_says_so(): void
    {
        $this->request('2024-01-10 10:00:00', ['model' => 'tres-ancien']);

        $this->page()->set('from', '2024-01-01')
            ->assertSee('La période est limitée à un an')
            ->assertDontSee('tres-ancien');
    }

    public function test_an_inverted_period_is_reported_and_matches_nothing(): void
    {
        $this->request();

        $this->page()->set('from', '2026-12-25')->set('to', '2026-12-01')
            ->assertSee('est après la date de fin')
            ->assertSee('Aucune requête IA sur cette période');
    }

    public function test_an_unreadable_date_is_ignored_and_reported(): void
    {
        $this->page()->set('from', '2026-13-45')->assertSee('Date de début non valide');
    }

    // --- Filtres ---

    public function test_the_user_filter_searches_the_email_and_the_name(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.com']);
        $bob = User::factory()->create(['name' => 'Bob Durand', 'email' => 'bob@example.com']);
        $this->request(attributes: ['user_id' => $alice->id, 'model' => 'modele-alice']);
        $this->request(attributes: ['user_id' => $bob->id, 'model' => 'modele-bob']);

        $this->page()->set('user', 'alice@')->assertSee('modele-alice')->assertDontSee('modele-bob')
            ->set('user', 'Durand')->assertSee('modele-bob')->assertDontSee('modele-alice');
    }

    public function test_the_account_filter_is_exact_and_can_be_cleared(): void
    {
        $alice = User::factory()->create(['name' => 'Alice Martin']);
        $bob = User::factory()->create();
        $this->request(attributes: ['user_id' => $alice->id, 'model' => 'modele-alice']);
        $this->request(attributes: ['user_id' => $bob->id, 'model' => 'modele-bob']);

        $this->page()->set('account', (string) $alice->id)
            ->assertSee('Requêtes de')
            ->assertSee('modele-alice')
            ->assertDontSee('modele-bob')
            ->call('clearAccount')
            ->assertSee('modele-bob');
    }

    public function test_the_model_and_status_filters_narrow_the_list(): void
    {
        $qwen = User::factory()->create(['name' => 'Compte-Qwen']);
        $llama = User::factory()->create(['name' => 'Compte-Llama']);
        $this->request(attributes: ['user_id' => $qwen->id, 'model' => 'qwen2.5:1.5b', 'status' => AnswerOutcome::Failed]);
        $this->request(attributes: ['user_id' => $llama->id, 'model' => 'llama3.2']);

        $this->page()
            ->set('model', 'qwen2.5:1.5b')->assertSee('Compte-Qwen')->assertDontSee('Compte-Llama')
            ->set('model', '')->set('status', 'answered')->assertSee('Compte-Llama')->assertDontSee('Compte-Qwen')
            ->set('status', 'failed')->assertSee('Compte-Qwen')->assertDontSee('Compte-Llama');
    }

    public function test_an_unknown_status_is_ignored_and_reported(): void
    {
        $user = User::factory()->create(['name' => 'Compte-Visible']);
        $this->request(attributes: ['user_id' => $user->id]);

        $this->page()->set('status', 'inconnu')->assertSee('Statut inconnu')->assertSee('Compte-Visible');
    }

    public function test_an_unknown_model_is_ignored_and_reported_like_an_unknown_status(): void
    {
        $user = User::factory()->create(['name' => 'Compte-Visible']);
        $this->request(attributes: ['user_id' => $user->id]);

        $this->page()->set('model', 'modele-jamais-vu')->assertSee('Modèle inconnu')->assertSee('Compte-Visible');
    }

    public function test_a_model_with_requests_outside_the_period_or_only_in_the_price_grid_is_not_reported(): void
    {
        $this->request('2026-01-10 10:00:00', ['model' => 'modele-ancien']);
        AiPricing::factory()->create(['model' => 'modele-grille-seule', 'effective_from' => '2026-01-01 00:00:00']);

        $this->page()
            ->set('model', 'modele-ancien')->assertDontSee('Modèle inconnu')
            ->set('model', 'modele-grille-seule')->assertDontSee('Modèle inconnu');
    }

    public function test_the_account_links_of_the_user_table_are_at_least_24_pixels_high_and_44_on_a_phone(): void
    {
        $user = User::factory()->create(['name' => 'Compte-Lien']);
        $this->request(attributes: ['user_id' => $user->id]);

        $html = (string) $this->page()->html();

        $this->assertSame(1, preg_match('/<a href="[^"]*\/'.$user->id.'"([^>]*)>Compte-Lien<\/a>/', $html, $link));
        $this->assertStringContainsString('min-h-11', $link[1]);
        $this->assertStringContainsString('lg:min-h-6', $link[1]);
        $this->assertStringContainsString('items-center', $link[1]);
    }

    public function test_an_invalid_account_number_is_ignored_and_reported(): void
    {
        $this->page()->set('account', 'abc')->assertSee('Numéro de compte non valide');
    }

    public function test_resetting_the_filters_restores_the_default_period(): void
    {
        $this->page()->set('from', '2026-01-01')->set('model', 'x')->set('status', 'failed')
            ->call('resetFilters')
            ->assertSet('from', '2026-11-30')
            ->assertSet('model', '')
            ->assertSet('status', '');
    }

    // --- Contenu ---

    public function test_the_totals_show_requests_tokens_and_cost_with_the_requests_that_have_no_cost(): void
    {
        $this->request();
        $this->request(attributes: ['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoPrice]);

        $this->page()
            ->assertSeeInOrder(['Requêtes', '2', 'Tokens en entrée', 'Coût estimé', MicroEuros::format(640)])
            ->assertSee('Hors 1 requête sans coût.');
    }

    public function test_every_cost_state_has_its_own_label_and_an_empty_cost_is_never_written_as_zero(): void
    {
        $this->request(attributes: ['model' => 'm-computed']);
        $this->request(attributes: ['model' => 'm-estimated', 'cost_status' => AiCostStatus::Estimated, 'input_tokens' => null, 'output_tokens' => null]);
        $this->request(attributes: ['model' => 'm-noprice', 'estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoPrice]);
        $this->request(attributes: ['model' => 'm-notokens', 'estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoTokens, 'input_tokens' => null, 'output_tokens' => null]);
        $this->request(attributes: ['model' => 'm-null', 'estimated_cost_micros' => null, 'cost_status' => null]);

        $this->page()
            ->assertSee('Estimé')
            ->assertSee('Sans prix')
            ->assertSee('Sans tokens')
            ->assertSee('Non calculé')
            ->assertSee(MicroEuros::format(640));
    }

    public function test_a_group_where_no_request_has_a_cost_shows_a_dash_never_zero_euros(): void
    {
        $this->request(attributes: ['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoPrice]);

        $this->page()
            ->assertDontSee(MicroEuros::format(0))
            ->assertSee('Hors 1 requête sans coût.');
    }

    public function test_a_group_with_some_requests_without_cost_carries_an_asterisk_for_screen_readers_too(): void
    {
        $this->request();
        $this->request(attributes: ['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoPrice]);

        $this->page()->assertSee('dont 1 requête sans coût')->assertSee('Un astérisque (*)');
    }

    public function test_a_deleted_account_is_labelled_and_a_request_without_status_shows_a_dash(): void
    {
        $this->request(attributes: ['user_id' => null, 'status' => null]);

        $this->page()->assertSee('Compte supprimé')->assertSee('Comptes supprimés');
    }

    public function test_the_listing_is_paginated_twenty_by_page(): void
    {
        foreach (range(1, 25) as $minute) {
            $number = str_pad((string) $minute, 2, '0', STR_PAD_LEFT);
            $user = User::factory()->create(['name' => 'Compte-'.$number]);
            $this->request('2026-12-20 10:'.$number.':00', ['user_id' => $user->id, 'estimated_cost_micros' => $minute * 100]);
        }

        // « Par utilisateur » montre les dix plus coûteux (comptes 16 à 25) : on lit les comptes 11 et 05 dans la liste des requêtes.
        $this->page()
            ->assertSee('25 requêtes')
            ->assertSee('Compte-11')->assertDontSee('Compte-05')
            ->call('gotoPage', 2)
            ->assertSee('Compte-05')->assertDontSee('Compte-11');
    }

    public function test_the_page_never_shows_a_question_or_an_answer(): void
    {
        $conversation = Conversation::factory()->create();
        $question = Message::factory()->create(['conversation_id' => $conversation->id, 'content' => 'QUESTION-SECRETE-DU-CLIENT']);
        $answer = Message::factory()->assistant()->create(['conversation_id' => $conversation->id, 'content' => 'REPONSE-SECRETE-DU-MODELE']);
        $this->request(attributes: ['message_id' => $answer->id]);
        $this->request(attributes: ['message_id' => $question->id]);

        $this->page()->assertDontSee('QUESTION-SECRETE-DU-CLIENT')->assertDontSee('REPONSE-SECRETE-DU-MODELE');
    }

    public function test_the_number_of_queries_does_not_depend_on_the_number_of_rows(): void
    {
        $this->request();
        DB::enableQueryLog();
        $this->page();
        $withOneRow = count(DB::getQueryLog());

        foreach (range(1, 19) as $index) {
            $this->request('2026-12-21 10:00:00', ['user_id' => User::factory()->create()->id]);
        }
        DB::flushQueryLog();
        $this->page();
        $withManyRows = count(DB::getQueryLog());

        $this->assertSame($withOneRow, $withManyRows);
        $this->assertLessThanOrEqual(16, $withManyRows);
    }
}
