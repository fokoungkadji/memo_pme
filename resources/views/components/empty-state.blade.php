@props(['title', 'icon' => 'folder-open', 'bordered' => true])

{{--
    État vide : ce qui manque et comment y remédier (texte dans le slot, boutons
    dans le slot `actions`). `bordered` : cadre pointillé, pour une liste vide.
--}}
<div {{ $attributes->class([
    'flex flex-col items-center gap-3 px-6 py-10 text-center',
    'rounded-card border border-dashed border-line-strong bg-surface' => $bordered,
]) }}>
    <span class="grid size-12 place-items-center rounded-sheet bg-accent-soft text-accent">
        <x-icon :name="$icon" size="size-6" />
    </span>

    <p class="text-base font-semibold text-ink">{{ $title }}</p>

    @if ($slot->isNotEmpty())
        <div class="max-w-md text-sm leading-relaxed text-muted">{{ $slot }}</div>
    @endif

    @isset($actions)
        <div class="mt-1 flex flex-wrap justify-center gap-3">{{ $actions }}</div>
    @endisset
</div>
