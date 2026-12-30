@props(['source'])

@php
    use App\Enums\SourceAvailability;

    $isAvailable = $source->availability === SourceAvailability::Available;
@endphp

{{--
    Une source sous une réponse (tâche 21.3) : numéro, titre (lien vers le document s'il existe encore),
    date, puis l'extrait ; un passage long se déplie (`sourceExcerpt`). Un document supprimé n'a ni lien ni
    extrait ; un passage changé garde son lien. Tout le texte passe par `{{ }}`.
--}}
<li id="{{ $source->anchor() }}" tabindex="-1" wire:key="{{ $source->anchor() }}" x-data="sourceExcerpt"
    data-more="{{ __('assistant.sources.show_passage') }}" data-less="{{ __('assistant.sources.hide_passage') }}"
    class="source-item rounded-md px-2 py-2 scroll-mt-24 focus-visible:outline-2 focus-visible:outline-focus">
    <div class="flex min-w-0 items-start gap-2">
        <span class="mt-0.5 inline-flex min-w-6 shrink-0 justify-center rounded-full bg-accent-soft px-1.5 text-xs font-semibold text-accent tabular-nums">
            <span aria-hidden="true">{{ $source->label() }}</span>
            <span class="sr-only">{{ __('assistant.sources.number', ['number' => $source->label()]) }}</span>
        </span>

        <div class="min-w-0 flex-1 space-y-1">
            <p class="text-sm font-medium wrap-anywhere">
                @if ($source->documentUrl !== null)
                    <a href="{{ $source->documentUrl }}" class="link -my-3 inline-block py-3 lg:my-0 lg:py-0">{{ $source->title }}</a>
                @else
                    <span>{{ $source->title }}</span>
                @endif
                @if ($source->dateLabel !== null)
                    <span class="ml-1 text-xs font-normal text-muted">{{ $source->dateLabel }}</span>
                @endif
            </p>

            @unless ($isAvailable)
                <p class="text-xs text-muted">{{ $source->availability->label() }}</p>
            @endunless

            @if ($source->passage !== null)
                @if ($source->isLong())
                    <p class="text-sm text-ink-soft wrap-anywhere" x-show="!open">{{ $source->excerpt }}</p>
                    <p id="{{ $source->anchor() }}-passage" class="text-sm whitespace-pre-line text-ink-soft wrap-anywhere" x-show="open" x-cloak>{{ $source->passage }}</p>
                    <button type="button" x-on:click="toggle()" x-bind:aria-expanded="expanded" aria-controls="{{ $source->anchor() }}-passage" aria-expanded="false"
                            class="link inline-flex min-h-11 items-center text-xs lg:min-h-8" x-text="label">{{ __('assistant.sources.show_passage') }}</button>
                @else
                    <p class="text-sm whitespace-pre-line text-ink-soft wrap-anywhere">{{ $source->passage }}</p>
                @endif
            @endif
        </div>
    </div>
</li>
