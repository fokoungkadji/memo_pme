@props(['chart'])

{{--
    Graphique par jour de la page « Coûts IA » (tâche 22.4) : un SVG dessiné côté serveur à partir de
    `AiCostChart` (positions déjà calculées). Aucun script ni style en ligne (la CSP les bloque) : les
    couleurs viennent de classes (`fill-accent`, `stroke-line`…) qui suivent le thème clair ou sombre.
    Alternative accessible : un résumé lu par les lecteurs d'écran (`role="img"`) et le tableau « Par jour »,
    qui donne les mêmes valeurs. Sous 40 rem de large, le graphique défile au lieu de rétrécir (texte lisible) :
    le cadre est en « direction : rtl » pour que le défilement parte du bord droit, côté jours récents, et le dessin
    en « ltr » pour que les jours se lisent toujours de gauche à droite (tâche 22.6).
--}}
@php
    $isCost = $chart->metric === \App\Enums\CostChartMetric::Cost;
    $title = $isCost ? 'Coût estimé par jour' : 'Requêtes par jour';
    $format = fn (int $value): string => \App\Support\AiCostChart::formatValue($value, $chart->metric);
    $dateOf = fn (string $day): string => \Illuminate\Support\Carbon::parse($day)->format('d/m/Y');

    if (! $chart->hasValues) {
        $summary = 'Aucun coût connu sur cette période : les jours qui ont des requêtes sont dessinés en pointillés.';
    } else {
        $unit = fn (int $value): string => $isCost ? $format($value) : $format($value).' '.($value > 1 ? 'requêtes' : 'requête');
        $total = $unit($chart->total);
        $summary = 'Du '.$dateOf($chart->firstDay).' au '.$dateOf($chart->lastDay).'. Total : '.$total.'. Jour le plus élevé : '.$dateOf($chart->peakDay).', '.$unit($chart->peakValue).'.';
    }

    $plotLeft = \App\Support\AiCostChart::LEFT;
    $plotRight = \App\Support\AiCostChart::WIDTH - \App\Support\AiCostChart::RIGHT;
    $hasUnknownDay = collect($chart->bars)->contains(fn (array $bar): bool => $bar['kind'] === 'unknown');
    $hasFlaggedDay = collect($chart->bars)->contains(fn (array $bar): bool => $bar['flagged']);
@endphp

<figure {{ $attributes->class(['min-w-0']) }}>
    <div class="overflow-x-auto rounded-card border border-line bg-surface p-3 [direction:rtl]" tabindex="0" role="region" aria-label="{{ $title }}, défilante si l’écran est étroit">
        <svg viewBox="0 0 {{ \App\Support\AiCostChart::WIDTH }} {{ \App\Support\AiCostChart::HEIGHT }}" class="h-auto w-full min-w-[40rem] [direction:ltr]" role="img" aria-labelledby="day-chart-title day-chart-desc" focusable="false">
            <title id="day-chart-title">{{ $title }}</title>
            <desc id="day-chart-desc">{{ $summary }}</desc>

            @foreach ($chart->ticks as $tick)
                <line x1="{{ $plotLeft }}" x2="{{ $plotRight }}" y1="{{ $tick['y'] }}" y2="{{ $tick['y'] }}" stroke-width="1" @class(['stroke-line-strong' => $loop->first, 'stroke-line' => ! $loop->first]) />
                @if ($chart->hasValues)
                    <text x="{{ $plotLeft - 6 }}" y="{{ $tick['y'] + 3.5 }}" text-anchor="end" class="fill-muted text-[11px]">{{ $tick['label'] }}</text>
                @endif
            @endforeach

            @foreach ($chart->bars as $bar)
                @if ($bar['kind'] === 'unknown')
                    <rect x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['width'] }}" height="{{ $bar['height'] }}" stroke-width="1.5" stroke-dasharray="3 2" class="fill-none stroke-muted"><title>{{ $bar['title'] }}</title></rect>
                @else
                    <rect x="{{ $bar['x'] }}" y="{{ $bar['y'] }}" width="{{ $bar['width'] }}" height="{{ $bar['height'] }}" class="fill-accent"><title>{{ $bar['title'] }}</title></rect>
                    @if ($bar['flagged'])
                        <text x="{{ $bar['x'] + $bar['width'] / 2 }}" y="{{ $bar['y'] - 3 }}" text-anchor="middle" aria-hidden="true" class="fill-muted text-[11px]">*</text>
                    @endif
                @endif
            @endforeach

            @foreach ($chart->axisLabels as $label)
                <text x="{{ $label['x'] }}" y="{{ $chart->baselineY + 16 }}" text-anchor="middle" class="fill-muted text-[11px]">{{ $label['text'] }}</text>
            @endforeach
        </svg>
    </div>

    <figcaption class="mt-2 space-y-1 text-xs text-muted">
        <p>
            <span aria-hidden="true">{{ $summary }}</span>
            Les mêmes valeurs sont dans le tableau « <a href="#cost-days-title" class="link">Par jour</a> » ci-dessous.
        </p>
        @if ($isCost)
            <p>Coût de la génération seulement (la préparation de la recherche n’est pas comptée), selon la grille tarifaire : une estimation, pas une facture.</p>
        @endif
        @if ($hasUnknownDay)
            <p>Barre en pointillés : aucune requête de ce jour n’a de coût connu. Ce n’est pas un jour à 0 €.</p>
        @endif
        @if ($hasFlaggedDay)
            <p>Astérisque (*) : le coût du jour est en partie estimé à partir du texte, ou certaines requêtes n’ont pas de coût.</p>
        @endif
    </figcaption>
</figure>
