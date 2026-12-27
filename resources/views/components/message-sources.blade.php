@props(['set', 'messageId'])

{{--
    Sources d'une réponse (tâche 21.3). Ce bloc est HORS de toute région `aria-live` (le fil du chat n'en
    est plus une) : un lecteur d'écran ne lit jamais le texte des extraits, seulement l'annonce
    « N sources citées » de la région `announce`. Sources citées dans l'ordre de leur numéro ; si rien
    n'est cité, les extraits consultés, repliés.
--}}
@if ($set->cited !== [])
    <section class="source-block border-t border-line pt-3" data-sources="cited" aria-labelledby="sources-title-{{ $messageId }}">
        <h3 id="sources-title-{{ $messageId }}" class="text-xs font-semibold text-muted">{{ trans_choice('assistant.sources.title', count($set->cited)) }}</h3>
        <ol class="mt-1 space-y-1">
            @foreach ($set->cited as $source)
                <x-source-item :source="$source" />
            @endforeach
        </ol>
    </section>
@elseif ($set->consulted !== [])
    <details wire:ignore.self class="source-block group border-t border-line pt-1" data-sources="consulted">
        <summary class="flex min-h-11 cursor-pointer items-center gap-1.5 text-xs font-semibold text-muted lg:min-h-9">
            <x-icon name="chevron-right" size="size-4 shrink-0 motion-safe:transition-transform group-open:rotate-90" />
            {{ __('assistant.sources.consulted') }}
        </summary>
        <ol class="mt-1 space-y-1">
            @foreach ($set->consulted as $source)
                <x-source-item :source="$source" />
            @endforeach
        </ol>
    </details>
@endif
