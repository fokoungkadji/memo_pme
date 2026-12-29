<?php

namespace Tests\Unit;

use App\Enums\CostChartMetric;
use App\Support\AiCostChart;
use App\Support\AiCostTotals;
use PHPUnit\Framework\TestCase;

/**
 * Géométrie du graphique par jour (tâche 22.4) : une barre par jour qui a des requêtes, hauteur
 * proportionnelle à une échelle ronde, jour sans coût connu dessiné à part (jamais comme un zéro).
 */
class AiCostChartTest extends TestCase
{
    private function day(int $requests, ?int $cost, int $estimated = 0, ?int $withoutCost = null): AiCostTotals
    {
        return new AiCostTotals(
            requests: $requests,
            costMicros: $cost ?? 0,
            withoutCost: $withoutCost ?? ($cost === null ? $requests : 0),
            estimatedCost: $estimated,
        );
    }

    private function plotHeight(): float
    {
        return AiCostChart::HEIGHT - AiCostChart::TOP - AiCostChart::BOTTOM;
    }

    public function test_there_is_one_bar_per_day_with_requests_and_none_for_an_empty_day(): void
    {
        $chart = AiCostChart::build([
            '2026-12-01' => $this->day(2, 100),
            '2026-12-02' => new AiCostTotals,
            '2026-12-03' => $this->day(1, 300),
        ], CostChartMetric::Cost);

        $this->assertSame(['2026-12-01', '2026-12-03'], array_column($chart->bars, 'day'));
    }

    public function test_an_empty_day_keeps_its_slot_so_the_dates_stay_aligned(): void
    {
        $chart = AiCostChart::build([
            '2026-12-01' => $this->day(1, 100),
            '2026-12-02' => new AiCostTotals,
            '2026-12-03' => $this->day(1, 100),
        ], CostChartMetric::Cost);

        $slot = (AiCostChart::WIDTH - AiCostChart::LEFT - AiCostChart::RIGHT) / 3;
        $first = $chart->bars[0];
        $last = $chart->bars[1];

        $this->assertEqualsWithDelta(2 * $slot, $last['x'] - $first['x'], 0.05);
    }

    public function test_the_height_of_a_bar_is_proportional_to_its_value_on_a_round_scale(): void
    {
        $chart = AiCostChart::build([
            '2026-12-01' => $this->day(1, 100),
            '2026-12-02' => $this->day(1, 200),
            '2026-12-03' => $this->day(1, 400),
        ], CostChartMetric::Cost);

        // Le plus grand jour (400) vaut exactement l'échelle (4 × 100) : toute la hauteur.
        $this->assertEqualsWithDelta($this->plotHeight(), $chart->bars[2]['height'], 0.05);
        $this->assertEqualsWithDelta($this->plotHeight() / 2, $chart->bars[1]['height'], 0.05);
        $this->assertEqualsWithDelta($this->plotHeight() / 4, $chart->bars[0]['height'], 0.05);
        // Toutes les barres reposent sur la ligne de base.
        foreach ($chart->bars as $bar) {
            $this->assertEqualsWithDelta($chart->baselineY, $bar['y'] + $bar['height'], 0.05);
        }
    }

    public function test_the_scale_goes_up_to_a_round_number_above_the_largest_value(): void
    {
        $chart = AiCostChart::build(['2026-12-01' => $this->day(1, 640)], CostChartMetric::Cost);

        // 640 / 4 = 160, arrondi à 200 : repères à 0, 200, 400, 600 et 800 micro-euros.
        $this->assertCount(5, $chart->ticks);
        $this->assertSame("0,00\u{00A0}€", $chart->ticks[0]['label']);
        $this->assertSame("0,0008\u{00A0}€", $chart->ticks[4]['label']);
        $this->assertEqualsWithDelta(640 / 800 * $this->plotHeight(), $chart->bars[0]['height'], 0.05);
    }

    public function test_a_day_with_requests_but_no_known_cost_is_a_dashed_placeholder_not_a_zero(): void
    {
        $chart = AiCostChart::build([
            '2026-12-01' => $this->day(3, null),
            '2026-12-02' => $this->day(1, 100),
        ], CostChartMetric::Cost);

        $this->assertSame('unknown', $chart->bars[0]['kind']);
        $this->assertNull($chart->bars[0]['value']);
        $this->assertSame((float) AiCostChart::UNKNOWN_BAR_HEIGHT, $chart->bars[0]['height']);
        $this->assertSame('bar', $chart->bars[1]['kind']);
        $this->assertStringContainsString('inconnu', $chart->bars[0]['title']);
    }

    public function test_a_day_with_an_estimated_or_partial_cost_is_flagged(): void
    {
        $chart = AiCostChart::build([
            '2026-12-01' => $this->day(2, 100, estimated: 1),
            '2026-12-02' => $this->day(2, 100, withoutCost: 1),
            '2026-12-03' => $this->day(2, 100),
        ], CostChartMetric::Cost);

        $this->assertTrue($chart->bars[0]['flagged']);
        $this->assertTrue($chart->bars[1]['flagged']);
        $this->assertFalse($chart->bars[2]['flagged']);
    }

    public function test_the_requests_metric_counts_requests_and_ignores_the_cost(): void
    {
        $chart = AiCostChart::build([
            '2026-12-01' => $this->day(3, null),
            '2026-12-02' => $this->day(1, 100, estimated: 1),
        ], CostChartMetric::Requests);

        $this->assertSame([3, 1], array_column($chart->bars, 'value'));
        $this->assertSame(['bar', 'bar'], array_column($chart->bars, 'kind'));
        $this->assertSame([false, false], array_column($chart->bars, 'flagged'));
        $this->assertSame(4, $chart->total);
        $this->assertTrue($chart->hasValues);
    }

    public function test_when_no_day_has_a_known_cost_the_scale_has_only_the_zero_line(): void
    {
        $chart = AiCostChart::build(['2026-12-01' => $this->day(2, null)], CostChartMetric::Cost);

        $this->assertCount(1, $chart->ticks);
        $this->assertFalse($chart->hasValues);
        $this->assertSame(0, $chart->total);
        $this->assertNull($chart->peakDay);
    }

    public function test_the_total_and_the_peak_day_come_from_the_known_values(): void
    {
        $chart = AiCostChart::build([
            '2026-12-01' => $this->day(1, 100),
            '2026-12-02' => $this->day(1, 500),
            '2026-12-03' => $this->day(1, 500),
            '2026-12-04' => $this->day(2, null),
        ], CostChartMetric::Cost);

        $this->assertSame(1100, $chart->total);
        $this->assertSame('2026-12-02', $chart->peakDay);
        $this->assertSame(500, $chart->peakValue);
        $this->assertSame('2026-12-01', $chart->firstDay);
        $this->assertSame('2026-12-04', $chart->lastDay);
    }

    public function test_a_year_of_days_gets_a_handful_of_axis_labels(): void
    {
        $days = [];
        for ($day = new \DateTimeImmutable('2026-01-01'); count($days) < 366; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = $this->day(1, 100);
        }

        $chart = AiCostChart::build($days, CostChartMetric::Cost);

        $this->assertCount(366, $chart->bars);
        $this->assertLessThanOrEqual(AiCostChart::MAX_AXIS_LABELS, count($chart->axisLabels));
        $this->assertSame('01/01', $chart->axisLabels[0]['text']);
        foreach ($chart->bars as $bar) {
            $this->assertGreaterThanOrEqual(1.0, $bar['width']);
        }
    }

    public function test_the_bars_stay_inside_the_plot_area(): void
    {
        $chart = AiCostChart::build([
            '2026-12-01' => $this->day(1, 123_456),
            '2026-12-02' => $this->day(1, 7),
        ], CostChartMetric::Cost);

        foreach ($chart->bars as $bar) {
            $this->assertGreaterThanOrEqual(AiCostChart::LEFT, $bar['x']);
            $this->assertLessThanOrEqual(AiCostChart::WIDTH - AiCostChart::RIGHT, $bar['x'] + $bar['width']);
            $this->assertGreaterThanOrEqual(AiCostChart::TOP, $bar['y']);
        }
    }

    public function test_no_days_gives_an_empty_chart(): void
    {
        $chart = AiCostChart::build([], CostChartMetric::Cost);

        $this->assertSame([], $chart->bars);
        $this->assertFalse($chart->hasValues);
    }
}
