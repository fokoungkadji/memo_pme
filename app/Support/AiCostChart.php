<?php

namespace App\Support;

use App\Enums\CostChartMetric;

/**
 * Géométrie du graphique par jour de la page « Coûts IA » (docs/ai.md § 28), calculée côté serveur : la vue
 * dessine un SVG à partir de ces nombres, sans JavaScript ni style en ligne (la CSP les bloque).
 *
 * Une barre par jour qui a des requêtes (un jour sans requête garde sa place, sans barre). Mesure « coût » :
 * un jour dont aucune requête n'a de coût connu est une barre pointillée de hauteur fixe (`kind` = unknown,
 * `value` = null), jamais un zéro ; un jour dont le coût est estimé ou partiel est marqué (`flagged`).
 * Les montants restent des entiers (micro-euros) ; seules les positions sont des nombres à virgule.
 */
final readonly class AiCostChart
{
    public const int WIDTH = 640;

    public const int HEIGHT = 260;

    public const int LEFT = 64;

    public const int RIGHT = 8;

    public const int TOP = 16;

    public const int BOTTOM = 28;

    /** Hauteur de la barre pointillée d'un jour sans coût connu. */
    public const int UNKNOWN_BAR_HEIGHT = 14;

    public const int MAX_AXIS_LABELS = 8;

    /** Nombre d'intervalles de l'échelle verticale. */
    private const int TICK_INTERVALS = 4;

    /**
     * @param  list<array{day: string, date: string, x: float, y: float, width: float, height: float, value: int|null, kind: 'bar'|'unknown', flagged: bool, title: string}>  $bars
     * @param  list<array{y: float, label: string}>  $ticks
     * @param  list<array{x: float, text: string}>  $axisLabels
     */
    public function __construct(
        public CostChartMetric $metric,
        public array $bars,
        public array $ticks,
        public array $axisLabels,
        public float $baselineY,
        public int $total,
        public bool $hasValues,
        public ?string $peakDay,
        public ?int $peakValue,
        public ?string $firstDay,
        public ?string $lastDay,
    ) {}

    /**
     * @param  array<string, AiCostTotals>  $days  clé : AAAA-MM-JJ, du plus ancien au plus récent (`AiCostReport::byDay()`)
     */
    public static function build(array $days, CostChartMetric $metric): self
    {
        $plotWidth = self::WIDTH - self::LEFT - self::RIGHT;
        $plotHeight = self::HEIGHT - self::TOP - self::BOTTOM;
        $baselineY = (float) (self::TOP + $plotHeight);
        $count = count($days);

        $maxValue = 0;
        foreach ($days as $totals) {
            $maxValue = max($maxValue, self::valueOf($totals, $metric) ?? 0);
        }

        $step = $maxValue === 0 ? 0 : self::niceCeiling(intdiv($maxValue + self::TICK_INTERVALS - 1, self::TICK_INTERVALS));
        $scaleMax = $step * self::TICK_INTERVALS;

        $ticks = [['y' => $baselineY, 'label' => self::formatValue(0, $metric)]];
        for ($i = 1; $i <= ($step === 0 ? 0 : self::TICK_INTERVALS); $i++) {
            $ticks[] = [
                'y' => self::round($baselineY - $plotHeight * $i / self::TICK_INTERVALS),
                'label' => self::formatValue($step * $i, $metric),
            ];
        }

        $slot = $count === 0 ? 0.0 : $plotWidth / $count;
        $barWidth = max(1.0, $slot * 0.7);
        $labelEvery = max(1, intdiv($count + self::MAX_AXIS_LABELS - 1, self::MAX_AXIS_LABELS));

        $bars = [];
        $axisLabels = [];
        $total = 0;
        $hasValues = false;
        $peakDay = null;
        $peakValue = null;
        $index = 0;

        foreach ($days as $day => $totals) {
            $x = self::round(self::LEFT + $index * $slot + ($slot - $barWidth) / 2);

            if ($index % $labelEvery === 0) {
                $axisLabels[] = ['x' => self::round(self::LEFT + ($index + 0.5) * $slot), 'text' => substr($day, 8, 2).'/'.substr($day, 5, 2)];
            }

            $index++;

            if ($totals->requests === 0) {
                continue;
            }

            $value = self::valueOf($totals, $metric);
            $date = substr($day, 8, 2).'/'.substr($day, 5, 2).'/'.substr($day, 0, 4);

            if ($value === null) {
                $bars[] = [
                    'day' => $day,
                    'date' => $date,
                    'x' => $x,
                    'y' => self::round($baselineY - self::UNKNOWN_BAR_HEIGHT),
                    'width' => self::round($barWidth),
                    'height' => (float) self::UNKNOWN_BAR_HEIGHT,
                    'value' => null,
                    'kind' => 'unknown',
                    'flagged' => false,
                    'title' => "{$date}\u{00A0}: coût inconnu",
                ];

                continue;
            }

            $flagged = $metric === CostChartMetric::Cost && ($totals->estimatedCost > 0 || $totals->withoutCost > 0);
            $height = $scaleMax === 0 ? 0.0 : max(1.0, self::round($plotHeight * $value / $scaleMax));

            $bars[] = [
                'day' => $day,
                'date' => $date,
                'x' => $x,
                'y' => self::round($baselineY - $height),
                'width' => self::round($barWidth),
                'height' => $height,
                'value' => $value,
                'kind' => 'bar',
                'flagged' => $flagged,
                'title' => "{$date}\u{00A0}: ".self::formatValue($value, $metric).($flagged ? ' (coût estimé ou partiel)' : ''),
            ];

            $total += $value;
            $hasValues = $hasValues || $value > 0 || $metric === CostChartMetric::Cost;

            if ($peakValue === null || $value > $peakValue) {
                $peakValue = $value;
                $peakDay = $day;
            }
        }

        return new self(
            metric: $metric,
            bars: $bars,
            ticks: $ticks,
            axisLabels: $axisLabels,
            baselineY: $baselineY,
            total: $total,
            hasValues: $hasValues,
            peakDay: $peakDay,
            peakValue: $peakValue,
            firstDay: array_key_first($days),
            lastDay: array_key_last($days),
        );
    }

    /**
     * Une valeur de l'axe écrite comme dans le reste de la page : euros à la française, ou nombre entier.
     */
    public static function formatValue(int $value, CostChartMetric $metric): string
    {
        return $metric === CostChartMetric::Cost ? MicroEuros::format($value) : NumberFormat::integer($value);
    }

    /**
     * La valeur d'un jour pour la mesure ; null quand le coût est inconnu (aucune requête du jour n'en a un).
     */
    private static function valueOf(AiCostTotals $totals, CostChartMetric $metric): ?int
    {
        if ($metric === CostChartMetric::Requests) {
            return $totals->requests;
        }

        if ($totals->requests === 0) {
            return 0;
        }

        return $totals->hasKnownCost() ? $totals->costMicros : null;
    }

    /**
     * Le plus petit nombre rond (1, 2, 5 ou 10 fois une puissance de dix) qui n'est pas inférieur à `$number`.
     */
    private static function niceCeiling(int $number): int
    {
        if ($number <= 1) {
            return 1;
        }

        $power = 1;
        while ($power * 10 <= $number) {
            $power *= 10;
        }

        foreach ([1, 2, 5, 10] as $multiple) {
            if ($number <= $multiple * $power) {
                return $multiple * $power;
            }
        }

        return 10 * $power;
    }

    private static function round(float $position): float
    {
        return round($position, 2);
    }
}
