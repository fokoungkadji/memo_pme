@props(['totals'])

{{--
    Coût total d'un groupe de requêtes IA (jour, compte, modèle). Seuls les coûts connus sont additionnés :
    un groupe dont aucune requête n'a de coût affiche « — » (jamais « 0 € »), et un groupe qui en compte
    certaines sans coût porte un astérisque lu aussi par les lecteurs d'écran.
--}}
<span {{ $attributes->class(['whitespace-nowrap tabular-nums']) }}>
    @if ($totals->hasKnownCost())
        {{ \App\Support\MicroEuros::format($totals->costMicros) }}
    @else
        <span class="text-muted">—</span>
    @endif
    @if ($totals->withoutCost > 0)
        <span class="text-muted" aria-hidden="true">*</span>
        <span class="sr-only">, dont {{ $totals->withoutCost }} {{ $totals->withoutCost > 1 ? 'requêtes' : 'requête' }} sans coût</span>
    @endif
</span>
