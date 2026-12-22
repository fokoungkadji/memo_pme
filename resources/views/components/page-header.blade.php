@props(['title', 'description' => null])

{{--
    En-tête d'une page de l'application : titre <h1>, phrase d'explication et
    actions principales (slot `actions`), qui passent sous le titre sur mobile.
--}}
<div {{ $attributes->class(['flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between']) }}>
    <div class="min-w-0">
        <h1 class="break-words text-2xl font-semibold tracking-tight text-ink sm:text-3xl">{{ $title }}</h1>
        @if ($description !== null)
            <p class="mt-1 text-sm text-muted">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap gap-3">{{ $actions }}</div>
    @endisset
</div>
