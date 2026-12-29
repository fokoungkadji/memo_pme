<?php

namespace Tests\Feature\Ai\Costs;

use App\Enums\AiCostStatus;
use App\Models\AiPricing;
use App\Models\AiRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `php artisan ai:compute-costs` calcule le coût des lignes de `ai_requests` dont le coût n'est pas encore
 * calculé (tâche 22.5). La grille de la migration de la 22.1 existe aussi dans ces tests (RefreshDatabase la
 * garde) : chaque test utilise un nom de modèle à lui.
 */
class ComputeAiCostsCommandTest extends TestCase
{
    use RefreshDatabase;

    private const MODEL = 'modele-de-test';

    public function test_a_dry_run_writes_nothing_and_shows_the_summary_by_status(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $this->uncomputed('2026-03-01 10:00:00', 1000, 500);
        $this->uncomputed('2026-03-02 10:00:00', null, null);
        $this->uncomputed('2026-03-03 10:00:00', 10, 10, 'modele-sans-prix');

        $this->artisan('ai:compute-costs', ['--dry-run' => true])
            ->expectsOutputToContain('Simulation')
            ->expectsOutputToContain('Calculé : 1')
            ->expectsOutputToContain('Sans tokens : 1')
            ->expectsOutputToContain('Sans prix : 1')
            ->expectsOutputToContain('Estimé : 0')
            ->assertSuccessful();

        $this->assertSame(3, AiRequest::query()->whereNull('cost_status')->count());
        $this->assertSame(0, AiRequest::query()->whereNotNull('estimated_cost_micros')->count());
    }

    public function test_it_computes_the_cost_with_the_price_in_force_on_the_date_of_the_request(): void
    {
        $old = $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $new = $this->price('2026-06-01 00:00:00', 3_000_000, 4_000_000);
        $beforeChange = $this->uncomputed('2026-03-01 10:00:00', 1000, 500);
        $afterChange = $this->uncomputed('2026-07-01 10:00:00', 1000, 500);

        $this->artisan('ai:compute-costs')->assertSuccessful();

        $beforeChange->refresh();
        $this->assertSame(2_000, $beforeChange->estimated_cost_micros);
        $this->assertSame(AiCostStatus::Computed, $beforeChange->cost_status);
        $this->assertSame($old->id, $beforeChange->ai_pricing_id);
        $afterChange->refresh();
        $this->assertSame(5_000, $afterChange->estimated_cost_micros);
        $this->assertSame($new->id, $afterChange->ai_pricing_id);
    }

    public function test_a_request_older_than_the_grid_takes_the_earliest_price_of_its_model(): void
    {
        $this->price('2026-06-01 00:00:00', 3_000_000, 4_000_000);
        $first = $this->price('2026-03-01 00:00:00', 1_000_000, 2_000_000);
        $this->price('2026-01-01 00:00:00', 500_000, 500_000, 'autre-modele');
        $beforeTheGrid = $this->uncomputed('2026-02-01 10:00:00', 1000, 500);

        $this->artisan('ai:compute-costs')
            ->expectsOutputToContain('Avant le début de la grille : 1')
            ->assertSuccessful();

        $beforeTheGrid->refresh();
        $this->assertSame(2_000, $beforeTheGrid->estimated_cost_micros);
        $this->assertSame(AiCostStatus::Computed, $beforeTheGrid->cost_status);
        $this->assertSame($first->id, $beforeTheGrid->ai_pricing_id);
    }

    public function test_the_dry_run_counts_the_requests_that_use_the_starting_grid(): void
    {
        $this->price('2026-03-01 00:00:00', 1_000_000, 2_000_000);
        $this->uncomputed('2026-02-01 10:00:00', 1000, 500);
        $this->uncomputed('2026-02-15 10:00:00', null, null);
        $this->uncomputed('2026-04-01 10:00:00', 1000, 500);

        $this->artisan('ai:compute-costs', ['--dry-run' => true])
            ->expectsOutputToContain('Avant le début de la grille : 2')
            ->assertSuccessful();

        $this->assertSame(3, AiRequest::query()->whereNull('cost_status')->count());
    }

    public function test_a_request_after_the_start_of_the_grid_is_not_counted_as_before_it(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $this->uncomputed('2026-03-01 10:00:00', 1000, 500);

        $this->artisan('ai:compute-costs', ['--dry-run' => true])
            ->expectsOutputToContain('Avant le début de la grille : 0')
            ->assertSuccessful();
    }

    public function test_a_model_without_any_price_is_marked_without_price_and_has_no_amount(): void
    {
        $request = $this->uncomputed('2026-03-01 10:00:00', 1000, 500, 'modele-sans-prix');

        $this->artisan('ai:compute-costs')->assertSuccessful();

        $request->refresh();
        $this->assertNull($request->estimated_cost_micros);
        $this->assertSame(AiCostStatus::NoPrice, $request->cost_status);
        $this->assertNull($request->ai_pricing_id);
    }

    public function test_without_both_token_counters_the_cost_stays_empty_and_is_marked_without_tokens(): void
    {
        $price = $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $noTokens = $this->uncomputed('2026-03-01 10:00:00', null, null);
        $onlyInput = $this->uncomputed('2026-03-02 10:00:00', 1000, null);

        $this->artisan('ai:compute-costs')->assertSuccessful();

        foreach ([$noTokens, $onlyInput] as $request) {
            $request->refresh();
            $this->assertNull($request->estimated_cost_micros, 'Un coût vide n\'est jamais compté comme zéro.');
            $this->assertSame(AiCostStatus::NoTokens, $request->cost_status);
            $this->assertSame($price->id, $request->ai_pricing_id);
        }
    }

    public function test_a_request_with_zero_tokens_gets_a_computed_cost_of_zero(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $request = $this->uncomputed('2026-03-01 10:00:00', 0, 0);

        $this->artisan('ai:compute-costs')->assertSuccessful();

        $request->refresh();
        $this->assertSame(0, $request->estimated_cost_micros);
        $this->assertSame(AiCostStatus::Computed, $request->cost_status);
    }

    public function test_a_request_that_already_has_a_status_is_never_recomputed(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $done = AiRequest::factory()->create([
            'model' => self::MODEL,
            'input_tokens' => 1000,
            'output_tokens' => 500,
            'estimated_cost_micros' => 7,
            'cost_status' => AiCostStatus::Estimated,
            'created_at' => Carbon::parse('2026-03-01 10:00:00', 'UTC'),
        ]);

        $this->artisan('ai:compute-costs')->expectsOutputToContain('Aucune requête à calculer')->assertSuccessful();

        $done->refresh();
        $this->assertSame(7, $done->estimated_cost_micros);
        $this->assertSame(AiCostStatus::Estimated, $done->cost_status);
    }

    public function test_a_second_run_finds_nothing_left_to_do(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $this->uncomputed('2026-03-01 10:00:00', 1000, 500);

        $this->artisan('ai:compute-costs')->assertSuccessful();
        $this->artisan('ai:compute-costs')->expectsOutputToContain('Aucune requête à calculer')->assertSuccessful();
    }

    public function test_every_row_is_processed_when_there_are_more_than_one_chunk(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);

        foreach (range(1, 7) as $day) {
            $this->uncomputed('2026-03-0'.$day.' 10:00:00', 1000, 500);
        }

        $this->artisan('ai:compute-costs', ['--chunk' => 2])
            ->expectsOutputToContain('Calculé : 7')
            ->assertSuccessful();

        $this->assertSame(0, AiRequest::query()->whereNull('cost_status')->count());
        $this->assertSame(7, AiRequest::query()->where('estimated_cost_micros', 2_000)->count());
    }

    public function test_the_model_name_is_matched_like_the_grid_does(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $request = $this->uncomputed('2026-03-01 10:00:00', 1000, 500, strtoupper(self::MODEL).':latest');

        $this->artisan('ai:compute-costs')->assertSuccessful();

        $this->assertSame(AiCostStatus::Computed, $request->refresh()->cost_status);
    }

    public function test_a_row_computed_by_someone_else_during_the_run_is_not_overwritten(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $request = $this->uncomputed('2026-03-01 10:00:00', 1000, 500);

        DB::table('ai_requests')->where('id', $request->id)->update(['cost_status' => 'estimated', 'estimated_cost_micros' => 9]);

        $this->artisan('ai:compute-costs')->assertSuccessful();

        $this->assertSame(9, $request->refresh()->estimated_cost_micros);
    }

    public function test_the_output_does_not_show_a_model_name(): void
    {
        $this->price('2026-01-01 00:00:00', 1_000_000, 2_000_000);
        $this->uncomputed('2026-03-01 10:00:00', 1000, 500);

        $this->artisan('ai:compute-costs', ['--dry-run' => true])
            ->doesntExpectOutputToContain(self::MODEL)
            ->assertSuccessful();
    }

    private function price(string $from, int $input, int $output, string $model = self::MODEL): AiPricing
    {
        return AiPricing::factory()->create([
            'model' => $model,
            'input_price_micros' => $input,
            'output_price_micros' => $output,
            'effective_from' => Carbon::parse($from, 'UTC'),
        ]);
    }

    private function uncomputed(string $at, ?int $input, ?int $output, string $model = self::MODEL): AiRequest
    {
        return AiRequest::factory()->create([
            'model' => $model,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'estimated_cost_micros' => null,
            'cost_status' => null,
            'ai_pricing_id' => null,
            'created_at' => Carbon::parse($at, 'UTC'),
        ]);
    }
}
