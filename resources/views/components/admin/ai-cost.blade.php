@props(['micros', 'status'])

{{--
    Coût d'une requête IA dans l'administration : le montant (génération seulement) et, quand il manque
    ou n'est pas exact, la raison. Un coût vide n'est jamais écrit « 0 ».
--}}
@php
    $statusValue = $status?->value;
    $reason = match (true) {
        $micros === null && $statusValue === null => 'not_computed',
        $micros === null => $statusValue,
        $statusValue === 'estimated' => 'estimated',
        default => null,
    };
@endphp

<span {{ $attributes->class(['inline-flex flex-wrap items-center gap-x-2 gap-y-1']) }}>
    @if ($micros !== null)
        <span class="tabular-nums text-ink">{{ \App\Support\MicroEuros::format($micros) }}</span>
    @else
        <span class="text-muted" aria-label="Coût non disponible">—</span>
    @endif
    @if ($reason !== null)
        <x-badge :tone="$micros === null ? 'warning' : 'neutral'" :dot="false">{{ __('admin.ai_costs.cost.'.$reason) }}</x-badge>
    @endif
</span>
