<?php

namespace Tests\Feature\Admin;

use App\Enums\AiCostStatus;
use App\Enums\AnswerOutcome;
use App\Livewire\Admin\AiCostIndex;
use App\Models\AiRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Graphique par jour de la page « Coûts IA » (tâche 22.4). Le temps est figé au 29/12/2026 12:00 UTC.
 */
class AiCostChartPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-29 12:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
    }

    private function page(): Testable
    {
        return Livewire::actingAs($this->admin)->test(AiCostIndex::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function request(string $at, array $attributes = []): AiRequest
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

    /**
     * Le SVG du graphique seul, tel que la page l'envoie.
     */
    private function svg(Testable $page): string
    {
        $this->assertSame(1, preg_match('#<svg viewBox="0 0 640 260".*?</svg>#s', $page->html(), $matches), 'Le graphique est absent de la page.');

        return $matches[0];
    }

    public function test_the_chart_shows_the_cost_by_default_with_the_cost_button_pressed(): void
    {
        $this->request('2026-12-20 10:00:00');

        $page = $this->page();

        $page->assertSet('metric', 'cout')->assertSee('Évolution par jour')->assertSee('Coût estimé par jour');
        $this->assertStringContainsString('Coût estimé par jour', $this->svg($page));
        $this->assertMatchesRegularExpression('#aria-pressed="true"[^>]*>\s*Coût#', $page->html());
        $this->assertMatchesRegularExpression('#aria-pressed="false"[^>]*>\s*Requêtes#', $page->html());
    }

    public function test_the_requests_button_switches_the_chart_to_requests(): void
    {
        $this->request('2026-12-20 10:00:00');

        $page = $this->page()->call('chooseMetric', 'requetes');

        $page->assertSet('metric', 'requetes');
        $this->assertStringContainsString('Requêtes par jour', $this->svg($page));
        $this->assertStringNotContainsString('Coût estimé par jour', $this->svg($page));
        $this->assertMatchesRegularExpression('#aria-pressed="true"[^>]*>\s*Requêtes#', $page->html());

        $this->assertStringContainsString('Coût estimé par jour', $this->svg($page->call('chooseMetric', 'cout')));
    }

    public function test_an_unknown_measure_in_the_address_falls_back_to_the_cost(): void
    {
        $this->request('2026-12-20 10:00:00');

        $page = Livewire::actingAs($this->admin)->withQueryParams(['mesure' => 'nimporte-quoi'])->test(AiCostIndex::class);

        $this->assertStringContainsString('Coût estimé par jour', $this->svg($page));
        $this->assertStringContainsString('Coût estimé par jour', $this->svg($page->call('chooseMetric', 'nimporte-quoi')));
        $page->assertSet('metric', 'cout');
    }

    public function test_the_measure_is_kept_in_the_address_only_when_it_is_not_the_default(): void
    {
        $this->request('2026-12-20 10:00:00');

        $this->page()->call('chooseMetric', 'requetes')->assertSet('metric', 'requetes');

        $this->actingAs($this->admin)
            ->get(route('admin.ai-costs.index', ['mesure' => 'requetes']))
            ->assertOk()
            ->assertSee('Requêtes par jour');
    }

    public function test_the_chart_has_one_bar_per_day_with_requests(): void
    {
        $this->request('2026-12-20 10:00:00');
        $this->request('2026-12-20 11:00:00');
        $this->request('2026-12-22 10:00:00');

        $this->assertSame(2, substr_count($this->svg($this->page()), 'class="fill-accent"'));
    }

    public function test_the_chart_follows_the_filters(): void
    {
        $this->request('2026-12-20 10:00:00', ['model' => 'm-a']);
        $this->request('2026-12-21 10:00:00', ['model' => 'm-b']);
        $this->request('2026-12-22 10:00:00', ['model' => 'm-b']);

        $page = $this->page();
        $this->assertSame(3, substr_count($this->svg($page), 'class="fill-accent"'));

        $page->set('model', 'm-b');
        $this->assertSame(2, substr_count($this->svg($page), 'class="fill-accent"'));
    }

    public function test_the_svg_has_neither_inline_style_nor_script_which_the_csp_would_block(): void
    {
        $this->request('2026-12-20 10:00:00');
        $this->request('2026-12-21 10:00:00', ['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoPrice]);

        $svg = $this->svg($this->page());

        $this->assertStringNotContainsString('style=', $svg);
        $this->assertStringNotContainsString('<script', $svg);
        $this->assertStringNotContainsString('onclick', $svg);
        $this->assertStringNotContainsString('<foreignObject', $svg);
    }

    public function test_the_svg_is_described_for_screen_readers(): void
    {
        $this->request('2026-12-20 10:00:00', ['estimated_cost_micros' => 1_500_000]);

        $svg = $this->svg($this->page());

        $this->assertStringContainsString('role="img"', $svg);
        $this->assertStringContainsString('aria-labelledby="day-chart-title day-chart-desc"', $svg);
        $this->assertStringContainsString('<desc id="day-chart-desc">', $svg);
        $this->assertMatchesRegularExpression("#Du 30/11/2026 au 29/12/2026\\. Total\u{00A0}: 1,50\u{00A0}€\\. Jour le plus élevé\u{00A0}: 20/12/2026, 1,50\u{00A0}€\\.#u", $svg);
    }

    public function test_the_values_are_also_available_as_a_table_and_the_chart_points_to_it(): void
    {
        $this->request('2026-12-20 10:00:00');

        $page = $this->page();

        $page->assertSee('Les mêmes valeurs sont dans le tableau')->assertSee('href="#cost-days-title"', false);
        $this->assertStringContainsString('id="cost-days-title"', $page->html());
        $this->assertStringContainsString('Requêtes, tokens et coût de chaque jour de la période', $page->html());
    }

    public function test_a_day_without_any_known_cost_is_dashed_and_never_drawn_as_zero_euros(): void
    {
        $this->request('2026-12-20 10:00:00', ['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoPrice]);

        $page = $this->page();
        $svg = $this->svg($page);

        $this->assertStringContainsString('stroke-dasharray', $svg);
        $this->assertStringNotContainsString('class="fill-accent"', $svg);
        $this->assertStringContainsString('coût inconnu', $svg);
        $this->assertStringNotContainsString("0,00\u{00A0}€", $svg);
        $page->assertSee('Barre en pointillés');
    }

    public function test_a_day_with_an_estimated_cost_carries_an_asterisk_and_its_legend(): void
    {
        $this->request('2026-12-20 10:00:00', ['cost_status' => AiCostStatus::Estimated]);

        $page = $this->page();

        $this->assertStringContainsString('>*</text>', $this->svg($page));
        $page->assertSee('Astérisque (*)');
    }

    public function test_a_clean_chart_has_no_asterisk_and_no_dashed_legend(): void
    {
        $this->request('2026-12-20 10:00:00');

        $page = $this->page();

        $this->assertStringNotContainsString('>*</text>', $this->svg($page));
        $page->assertDontSee('Barre en pointillés')->assertDontSee('Astérisque (*)');
    }

    public function test_the_cost_chart_says_generation_only_and_estimate(): void
    {
        $this->request('2026-12-20 10:00:00');

        $this->page()->assertSee('Coût de la génération seulement')->assertSee('une estimation, pas une facture');
    }

    public function test_the_chart_is_absent_when_no_request_matches(): void
    {
        $page = $this->page();

        $page->assertDontSee('Évolution par jour')->assertSee('Aucune requête IA sur cette période.');
        $this->assertStringNotContainsString('day-chart-title', $page->html());
    }

    public function test_the_chart_never_contains_a_question_or_an_answer(): void
    {
        $this->request('2026-12-20 10:00:00');

        $svg = $this->svg($this->page());

        $this->assertDoesNotMatchRegularExpression('#@|\bquestion\b|\bréponse\b#iu', strip_tags($svg));
    }

    public function test_the_scrolling_frame_opens_on_the_most_recent_days_on_a_narrow_screen(): void
    {
        $this->request('2026-12-20 10:00:00');

        // Le cadre qui défile est en « direction: rtl » (le défilement part du bord droit, côté jours récents) ;
        // le dessin reste en « ltr » (les jours se lisent de gauche à droite).
        $html = (string) $this->page()->html();

        $this->assertMatchesRegularExpression('/<div class="[^"]*\[direction:rtl\][^"]*"[^>]*role="region"/', $html);
        $this->assertMatchesRegularExpression('/<svg [^>]*class="[^"]*\[direction:ltr\][^"]*"/', $html);
    }
}
