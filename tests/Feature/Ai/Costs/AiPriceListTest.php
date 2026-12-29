<?php

namespace Tests\Feature\Ai\Costs;

use App\Models\AiPricing;
use App\Services\AiPriceList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Quel prix s'applique à quelle date (tâche 22.1) : la ligne la plus récente dont la date d'effet est
 * passée, jamais une ligne future, et le même modèle sous ses deux écritures (`x` et `x:latest`).
 */
class AiPriceListTest extends TestCase
{
    use RefreshDatabase;

    private const MODEL = 'modele-de-test';

    public function test_the_most_recent_line_already_in_effect_is_used(): void
    {
        $old = $this->price('2026-01-01 00:00:00', 100);
        $current = $this->price('2026-06-01 00:00:00', 200);
        $this->price('2026-12-31 00:00:00', 300);

        $found = app(AiPriceList::class)->priceFor(self::MODEL, Carbon::parse('2026-08-15 12:00:00', 'UTC'));

        $this->assertTrue($found?->is($current));
        $this->assertFalse($found?->is($old));
    }

    public function test_a_price_that_starts_later_is_not_applied_yet(): void
    {
        $this->price('2026-06-01 00:00:00', 200);

        $this->assertNull(app(AiPriceList::class)->priceFor(self::MODEL, Carbon::parse('2026-05-31 23:59:59', 'UTC')));
    }

    public function test_the_effective_date_itself_is_included(): void
    {
        $line = $this->price('2026-06-01 00:00:00', 200);

        $found = app(AiPriceList::class)->priceFor(self::MODEL, Carbon::parse('2026-06-01 00:00:00', 'UTC'));

        $this->assertTrue($found?->is($line));
    }

    public function test_a_date_given_in_another_time_zone_is_compared_as_the_same_moment(): void
    {
        $line = $this->price('2026-06-01 00:00:00', 200);

        // 01:00 à Paris (UTC+2 en juin) = 23:00 UTC la veille : pas encore en vigueur.
        $this->assertNull(app(AiPriceList::class)->priceFor(self::MODEL, Carbon::parse('2026-06-01 01:00:00', 'Europe/Paris')));
        // 02:00 à Paris = 00:00 UTC : en vigueur.
        $this->assertTrue(app(AiPriceList::class)->priceFor(self::MODEL, Carbon::parse('2026-06-01 02:00:00', 'Europe/Paris'))?->is($line));
    }

    public function test_two_lines_with_the_same_effective_date_keep_the_one_added_last(): void
    {
        $this->price('2026-06-01 00:00:00', 200);
        $corrected = $this->price('2026-06-01 00:00:00', 250);

        $found = app(AiPriceList::class)->priceFor(self::MODEL, Carbon::parse('2026-07-01', 'UTC'));

        $this->assertTrue($found?->is($corrected));
    }

    public function test_another_model_is_never_mixed_in(): void
    {
        $this->price('2026-01-01 00:00:00', 100, model: 'autre-modele');

        $this->assertNull(app(AiPriceList::class)->priceFor(self::MODEL, Carbon::parse('2026-07-01', 'UTC')));
    }

    public function test_an_unknown_model_has_no_price(): void
    {
        $this->assertNull(app(AiPriceList::class)->priceFor('modele-inconnu', Carbon::parse('2026-07-01', 'UTC')));
    }

    public function test_the_latest_tag_is_the_same_model(): void
    {
        $line = $this->price('2026-01-01 00:00:00', 100);

        $this->assertTrue(app(AiPriceList::class)->priceFor(self::MODEL.':latest', Carbon::parse('2026-07-01', 'UTC'))?->is($line));
    }

    public function test_the_lookup_is_a_single_query(): void
    {
        $this->price('2026-01-01 00:00:00', 100);
        $this->price('2026-03-01 00:00:00', 150);

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        app(AiPriceList::class)->priceFor(self::MODEL, Carbon::parse('2026-07-01', 'UTC'));

        $this->assertSame(1, $queries);
    }

    public function test_the_earliest_line_of_a_model_is_its_starting_grid(): void
    {
        $this->price('2026-06-01 00:00:00', 200);
        $first = $this->price('2026-01-01 00:00:00', 100);
        $this->price('2026-03-01 00:00:00', 150);

        $this->assertTrue(app(AiPriceList::class)->earliestFor(self::MODEL)?->is($first));
    }

    public function test_the_earliest_line_of_a_model_without_a_price_is_null(): void
    {
        $this->assertNull(app(AiPriceList::class)->earliestFor('modele-sans-prix'));
    }

    public function test_two_earliest_lines_at_the_same_date_take_the_first_one_added(): void
    {
        $first = $this->price('2026-01-01 00:00:00', 100);
        $this->price('2026-01-01 00:00:00', 110);

        $this->assertTrue(app(AiPriceList::class)->earliestFor(self::MODEL)?->is($first));
    }

    public function test_the_earliest_line_is_found_under_the_other_writing_of_the_model_name(): void
    {
        $first = $this->price('2026-01-01 00:00:00', 100);

        $this->assertTrue(app(AiPriceList::class)->earliestFor(self::MODEL.':latest')?->is($first));
    }

    private function price(string $effectiveFrom, int $inputMicros, string $model = self::MODEL): AiPricing
    {
        return AiPricing::factory()->create([
            'model' => $model,
            'input_price_micros' => $inputMicros,
            'output_price_micros' => $inputMicros * 2,
            'effective_from' => Carbon::parse($effectiveFrom, 'UTC'),
        ]);
    }
}
