@props(['label', 'value', 'href' => null, 'tone' => 'default'])

{{--
    Chiffre clé du tableau de bord : libellé, valeur (déjà mise en forme) et précision
    facultative (slot). Avec `href`, la tuile entière mène à la liste correspondante.
    tone="danger" quand la valeur demande une action (valeur non nulle).
--}}
@php
    $valueClasses = ['mt-1 text-lg font-semibold tabular-nums wrap-anywhere min-[400px]:text-2xl', 'text-danger' => $tone === 'danger', 'text-ink' => $tone !== 'danger'];
    $boxClasses = 'block h-full rounded-card border border-line bg-surface p-4';
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class([$boxClasses, 'group transition-colors hover:border-accent']) }}>
        <p class="text-sm text-muted group-hover:text-accent">{{ $label }}</p>
        <p @class($valueClasses)>{{ $value }}</p>
        @if ($slot->isNotEmpty())
            <p class="mt-1 text-xs text-muted">{{ $slot }}</p>
        @endif
    </a>
@else
    <div {{ $attributes->class([$boxClasses]) }}>
        <p class="text-sm text-muted">{{ $label }}</p>
        <p @class($valueClasses)>{{ $value }}</p>
        @if ($slot->isNotEmpty())
            <p class="mt-1 text-xs text-muted">{{ $slot }}</p>
        @endif
    </div>
@endif
