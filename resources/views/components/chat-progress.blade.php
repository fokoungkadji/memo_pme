@props(['step' => 1, 'queueAhead' => null])

{{--
    Indicateur d'étapes de la réponse en direct (tâche 21.2). Rendu côté serveur, envoyé tel quel par
    `wire:stream` (aucun Alpine dedans, aucun style en ligne). Visuel seulement : les lecteurs d'écran
    reçoivent les changements d'étape par la région `announce` du chat.
    Étapes : 1 recherche dans les documents, 2 lecture des extraits (avec la position dans la file),
    3 rédaction.
--}}
@php
    $steps = [
        1 => __('assistant.chat.live.steps.searching'),
        2 => __('assistant.chat.live.steps.reading'),
        3 => __('assistant.chat.live.steps.writing'),
    ];
@endphp

<ol class="flex flex-col gap-1.5 text-sm" data-step="{{ $step }}">
    @foreach ($steps as $number => $label)
        @php
            $state = $number < $step ? 'done' : ($number === $step ? 'current' : 'pending');
        @endphp
        <li data-state="{{ $state }}" class="flex items-center gap-2 {{ $state === 'pending' ? 'text-muted' : 'text-ink' }}">
            @if ($state === 'done')
                <x-icon name="check" size="size-4 shrink-0 text-accent" />
            @elseif ($state === 'current')
                <span data-loading class="inline-flex size-4 shrink-0 items-center justify-center"><span class="button-spinner" aria-hidden="true"></span></span>
            @else
                <span class="size-4 shrink-0 rounded-full border border-line-strong" aria-hidden="true"></span>
            @endif

            <span>
                {{ $label }}
                @if ($number === 2 && $state === 'current' && $queueAhead !== null)
                    <span class="text-muted">· {{ trans_choice('assistant.chat.live.queue', $queueAhead, ['count' => \App\Support\NumberFormat::integer($queueAhead)]) }}</span>
                @endif
            </span>
        </li>
    @endforeach

    @if ($step < 3)
        <li class="text-xs text-muted">{{ __('assistant.chat.live.slow_hint') }}</li>
    @endif
</ol>
