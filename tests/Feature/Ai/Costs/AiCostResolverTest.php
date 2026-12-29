<?php

namespace Tests\Feature\Ai\Costs;

use App\Enums\AiCostStatus;
use App\Models\AiPricing;
use App\Services\AiCostResolver;
use App\Support\AiCost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Le coût d'une requête et son état (tâche 22.1) : calculé avec les tokens de l'API, estimé à partir du
 * texte seulement quand l'API n'en a pas donné, vide sinon, et vide aussi quand le modèle n'a pas de prix.
 */
class AiCostResolverTest extends TestCase
{
    use RefreshDatabase;

    private const MODEL = 'modele-de-test';

    private AiPricing $pricing;

    private Carbon $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->now = Carbon::parse('2026-12-28 10:00:00', 'UTC');
        // 1 µ€ par token en entrée, 2 µ€ par token en sortie : le coût se lit directement.
        $this->pricing = AiPricing::factory()->create([
            'model' => self::MODEL,
            'input_price_micros' => 1_000_000,
            'output_price_micros' => 2_000_000,
            'effective_from' => Carbon::parse('2026-01-01', 'UTC'),
        ]);
    }

    public function test_tokens_read_from_the_api_give_a_computed_cost(): void
    {
        $cost = $this->resolve(inputTokens: 1_150, outputTokens: 45);

        $this->assertSame(AiCostStatus::Computed, $cost->status);
        $this->assertSame(1_150 + 90, $cost->micros);
        $this->assertSame($this->pricing->id, $cost->pricingId);
    }

    public function test_api_tokens_win_over_the_estimate(): void
    {
        $cost = $this->resolve(inputTokens: 100, outputTokens: 10, estimatedInputTokens: 5_000, estimatedOutputTokens: 5_000);

        $this->assertSame(AiCostStatus::Computed, $cost->status);
        $this->assertSame(120, $cost->micros);
    }

    public function test_without_api_tokens_the_estimate_is_used_and_marked_as_such(): void
    {
        $cost = $this->resolve(estimatedInputTokens: 1_000, estimatedOutputTokens: 20);

        $this->assertSame(AiCostStatus::Estimated, $cost->status);
        $this->assertSame(1_040, $cost->micros);
        $this->assertSame($this->pricing->id, $cost->pricingId);
    }

    public function test_only_one_of_the_two_api_counters_is_not_enough_to_compute(): void
    {
        $cost = $this->resolve(inputTokens: 100, outputTokens: null);

        $this->assertSame(AiCostStatus::NoTokens, $cost->status);
        $this->assertNull($cost->micros);
    }

    public function test_a_partial_api_answer_falls_back_to_the_estimate_when_there_is_one(): void
    {
        $cost = $this->resolve(inputTokens: null, outputTokens: 40, estimatedInputTokens: 200, estimatedOutputTokens: 40);

        $this->assertSame(AiCostStatus::Estimated, $cost->status);
        $this->assertSame(280, $cost->micros);
    }

    public function test_without_tokens_and_without_estimate_the_cost_stays_empty(): void
    {
        $cost = $this->resolve();

        $this->assertSame(AiCostStatus::NoTokens, $cost->status);
        $this->assertNull($cost->micros);
        $this->assertSame($this->pricing->id, $cost->pricingId, 'Le prix qui aurait servi est connu, pas le volume.');
    }

    public function test_zero_tokens_are_a_real_count_not_a_missing_one(): void
    {
        $cost = $this->resolve(inputTokens: 0, outputTokens: 0);

        $this->assertSame(AiCostStatus::Computed, $cost->status);
        $this->assertSame(0, $cost->micros);
    }

    public function test_a_model_without_price_gives_no_cost_whatever_the_tokens(): void
    {
        $cost = app(AiCostResolver::class)->resolve('modele-sans-prix', $this->now, 100, 10);

        $this->assertSame(AiCostStatus::NoPrice, $cost->status);
        $this->assertNull($cost->micros);
        $this->assertNull($cost->pricingId);
    }

    public function test_a_price_that_is_not_in_effect_yet_counts_as_no_price(): void
    {
        $cost = app(AiCostResolver::class)->resolve(self::MODEL, Carbon::parse('2025-12-31', 'UTC'), 100, 10);

        $this->assertSame(AiCostStatus::NoPrice, $cost->status);
    }

    public function test_a_new_price_changes_the_next_cost_only(): void
    {
        $before = $this->resolve(inputTokens: 1_000, outputTokens: 0);

        AiPricing::factory()->create([
            'model' => self::MODEL,
            'input_price_micros' => 5_000_000,
            'output_price_micros' => 5_000_000,
            'effective_from' => Carbon::parse('2026-12-28 12:00:00', 'UTC'),
        ]);

        $afterTheChange = app(AiCostResolver::class)->resolve(self::MODEL, Carbon::parse('2026-12-28 13:00:00', 'UTC'), 1_000, 0);
        $stillBefore = app(AiCostResolver::class)->resolve(self::MODEL, $this->now, 1_000, 0);

        $this->assertSame(1_000, $before->micros);
        $this->assertSame(5_000, $afterTheChange->micros);
        $this->assertSame(1_000, $stillBefore->micros, 'Une date antérieure garde l\'ancien prix.');
    }

    private function resolve(
        ?int $inputTokens = null,
        ?int $outputTokens = null,
        ?int $estimatedInputTokens = null,
        ?int $estimatedOutputTokens = null,
    ): AiCost {
        return app(AiCostResolver::class)->resolve(
            self::MODEL,
            $this->now,
            $inputTokens,
            $outputTokens,
            $estimatedInputTokens,
            $estimatedOutputTokens,
        );
    }
}
